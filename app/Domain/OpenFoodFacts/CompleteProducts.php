<?php

namespace App\Domain\OpenFoodFacts;

use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Product;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Fills the empty fields of the products of a household that have a barcode, once, from
 * Open Food Facts (data-model.md, "Completamento da Open Food Facts").
 *
 * The completion is a change of the server: it takes a new seq, so devices receive it with
 * their next sync, and it is not recorded in operations.
 */
class CompleteProducts implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public function __construct(public readonly string $householdId) {}

    /**
     * One job per household at a time: a product Open Food Facts does not know stays
     * pending, so every sync would otherwise queue another job and multiply the requests.
     */
    public function uniqueId(): string
    {
        return $this->householdId;
    }

    /**
     * Waits (seconds) before each new attempt, growing.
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
                $this->complete($product->id, $product->barcode, Lookup::fields($found), $sequence);
            }
        }
    }

    /**
     * @param  array{name: ?string, brand: ?string, quantity: ?string, shape: ?string, categories: list<string>}  $fields
     */
    private function complete(string $productId, string $barcode, array $fields, Sequence $sequence): void
    {
        DB::transaction(function () use ($productId, $barcode, $fields, $sequence): void {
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
            ];

            foreach ($values as $column => $value) {
                if ($product->{$column} === null && $value !== null) {
                    $product->{$column} = $value;
                }
            }

            $product->off_completed_at = Date::now();
            $product->seq = $sequence->next($household);
            $product->save();
        });
    }

    /**
     * Open Food Facts did not answer: the products stay as they are and the job tries again
     * later. With the sync driver there is no later; the next sync starts it again.
     */
    private function retryLater(): void
    {
        // The last attempt just ends: a long outage must not end in failed_jobs.
        if ($this->attempts() >= $this->tries) {
            return;
        }

        $backoff = $this->backoff();

        $this->release($backoff[min(max($this->attempts(), 1), count($backoff)) - 1]);
    }
}
