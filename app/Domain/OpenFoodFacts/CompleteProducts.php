<?php

namespace App\Domain\OpenFoodFacts;

use App\Domain\PackageQuantity;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\OffProduct;
use App\Models\Product;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Fills the empty fields of the products of a household that have a barcode, once, from
 * Open Food Facts (data-model.md, "Completamento da Open Food Facts").
 *
 * The completion is a change of the server: it takes a new seq, so devices receive it with
 * their next sync, and it is not recorded in operations.
 */
class CompleteProducts implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * Rounds while Open Food Facts does not answer: the first and one after each backoff.
     */
    public const ROUNDS = 6;

    /**
     * Retries after an unexpected error (a database error, for example).
     */
    public int $tries = 3;

    /**
     * Seconds after which the lock expires even if its job was lost: longer than the
     * longest wait of a queued round, and than all of them together.
     */
    public int $uniqueFor = 86400;

    /**
     * @param  int  $round  1 for the job queued by a sync, then one more for each round
     *                      queued while Open Food Facts does not answer.
     * @param  ?string  $locale  Language of the sync that queued the job: the names come in it,
     *                           else in English (Lookup::fields); null for the one of the queue.
     */
    public function __construct(
        public readonly string $householdId,
        public readonly int $round = 1,
        public readonly ?string $locale = null,
    ) {}

    /**
     * At most one waiting job per household: a product Open Food Facts does not know stays
     * pending, so every sync would otherwise queue another job and multiply the requests.
     * The lock is released when the job starts, so a sync arriving while it runs queues the
     * next one for the products it adds.
     */
    public function uniqueId(): string
    {
        return $this->householdId;
    }

    /**
     * Queues the completion, in the language of the owner, for each household that is not
     * deleted and has products with these codes still to complete.
     *
     * @param  list<string>  $barcodes
     * @return list<string> The households.
     */
    public static function dispatchForPending(array $barcodes): array
    {
        $households = [];
        foreach (array_chunk(array_values(array_unique($barcodes)), 500) as $codes) {
            $ids = Product::whereIn('barcode', $codes)
                ->whereNull('off_completed_at')
                ->whereIn('household_id', Household::query()->select('id'))
                ->distinct()
                ->pluck('household_id');

            foreach ($ids as $id) {
                $households[(string) $id] = true;
            }
        }

        $households = array_map('strval', array_keys($households));
        foreach ($households as $householdId) {
            self::dispatch($householdId, 1, self::ownerLocale($householdId));
        }

        return $households;
    }

    private static function ownerLocale(string $householdId): ?string
    {
        $locale = DB::table('household_members')
            ->join('users', 'users.id', '=', 'household_members.user_id')
            ->where('household_members.household_id', $householdId)
            ->where('household_members.role', 'owner')
            ->value('users.locale');

        return is_string($locale) && $locale !== '' ? $locale : null;
    }

    /**
     * Waits (seconds) before each new round, and before each retry, growing.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 14400];
    }

    public function handle(Lookup $lookup, Sequence $sequence): void
    {
        $products = Product::where('household_id', $this->householdId)
            ->whereNotNull('barcode')
            ->whereNull('off_completed_at')
            ->orderBy('id')
            ->get(['id', 'barcode']);

        foreach ($products as $product) {
            try {
                // Outside the transaction: the household is never locked while waiting for the network.
                $found = $lookup->find($product->barcode);
            } catch (OpenFoodFactsUnavailable) {
                $this->retryLater();

                return;
            }

            if ($found->found) {
                $this->complete($product->id, $product->barcode, $found, $sequence);
            }
        }
    }

    private function complete(string $productId, string $barcode, OffProduct $found, Sequence $sequence): void
    {
        $fields = Lookup::fields($found, $this->locale);

        DB::transaction(function () use ($productId, $barcode, $found, $fields, $sequence): void {
            $household = Household::whereKey($this->householdId)->lockForUpdate()->first();
            if ($household === null) {
                return;
            }

            $product = Product::where('household_id', $household->getKey())->whereKey($productId)->first();
            if ($product === null || $product->barcode !== $barcode || $product->off_completed_at !== null) {
                return;
            }

            $values = [
                'name' => $fields['name'],
                'brand' => $fields['brand'],
                'package_description' => $fields['quantity'],
                'off_shape' => $fields['shape'],
                // Only a multipack ever gives a value: a quantity that is not one leaves it null.
                'units_per_package' => PackageQuantity::units($fields['quantity']),
            ];

            foreach ($values as $column => $value) {
                if ($product->{$column} === null && $value !== null) {
                    $product->{$column} = $value;
                }
            }

            // After the fill: a field equal to the Open Food Facts value is remembered, written here or not.
            $product->off_values = OffValues::remember($product, $found, array_values(array_unique([$this->locale ?? App::getLocale(), ...OffValues::householdLocales($this->householdId)])));
            $product->off_completed_at = Date::now();
            $product->seq = $sequence->next($household);
            $product->save();
        });
    }

    /**
     * Open Food Facts did not answer: the products stay as they are and a new round is
     * queued for later. It is a new job, which takes the lock while it waits, so syncs in
     * the meantime do not queue more; if a sync already queued one, that one covers the
     * products and the new round is not queued. With the sync driver there is no later;
     * the next sync starts it again.
     */
    private function retryLater(): void
    {
        // The last round just ends: a long outage must not end in failed_jobs.
        if ($this->round >= self::ROUNDS || $this->job === null || $this->job instanceof SyncJob) {
            return;
        }

        $backoff = $this->backoff();

        self::dispatch($this->householdId, $this->round + 1, $this->locale)
            ->onConnection($this->job->getConnectionName())
            ->onQueue($this->job->getQueue())
            ->delay($backoff[min($this->round, count($backoff)) - 1]);
    }
}
