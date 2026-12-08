<?php

namespace App\Domain\OpenFoodFacts;

use App\Domain\PackageQuantity;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\OffProduct;
use App\Models\Product;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Brings the current effective Open Food Facts values (data with the corrections on top) to
 * the catalog products of a household that still hold the value they received from there
 * (OffValues). Like the completion, it is a change of the server: it takes a new seq and is
 * not recorded in operations.
 */
class PropagateOffProducts implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * Retries after an unexpected error (a database error, for example).
     */
    public int $tries = 3;

    /**
     * Seconds after which the lock expires even if its job was lost.
     */
    public int $uniqueFor = 86400;

    /**
     * @param  list<string>  $barcodes  Normalized barcodes whose cached product changed.
     */
    public function __construct(
        public readonly string $householdId,
        public readonly array $barcodes,
    ) {}

    /**
     * One waiting job for the same household and the same codes; a job with other codes is
     * a different one, so no code is lost.
     */
    public function uniqueId(): string
    {
        $barcodes = array_values(array_unique($this->barcodes));
        sort($barcodes);

        return $this->householdId.':'.sha1(implode(',', $barcodes));
    }

    /**
     * Queues one job for each household that is not deleted and has completed products with
     * these codes.
     *
     * @param  list<string>  $barcodes
     * @return int The number of households.
     */
    public static function dispatchForBarcodes(array $barcodes): int
    {
        if ($barcodes === []) {
            return 0;
        }

        // In chunks: a long list of codes would exceed the parameters a query may have.
        $rows = collect();
        foreach (array_chunk(array_values(array_unique($barcodes)), 500) as $codes) {
            $rows = $rows->concat(self::completedProducts($codes)->distinct()->get(['household_id', 'barcode']));
        }

        foreach ($rows->groupBy('household_id') as $householdId => $group) {
            self::dispatch((string) $householdId, $group->pluck('barcode')->unique()->values()->all())->afterCommit();
        }

        return $rows->pluck('household_id')->unique()->count();
    }

    /**
     * How many households not deleted have a completed product with the code.
     */
    public static function householdsWith(string $barcode): int
    {
        return self::completedProducts([$barcode])->distinct()->count('household_id');
    }

    /**
     * @param  list<string>  $barcodes
     * @return Builder<Product>
     */
    private static function completedProducts(array $barcodes): Builder
    {
        return Product::whereIn('barcode', $barcodes)
            ->whereNotNull('off_completed_at')
            ->whereIn('household_id', Household::query()->select('id'));
    }

    public function handle(Sequence $sequence): void
    {
        $products = Product::where('household_id', $this->householdId)
            ->whereIn('barcode', $this->barcodes)
            ->whereNotNull('off_completed_at')
            ->orderBy('id')
            ->get(['id', 'barcode']);

        // Outside the transaction: the household is not locked while the cache is read.
        $cached = OffProduct::whereIn('barcode', $this->barcodes)->where('found', true)->get()->keyBy('barcode');

        foreach ($products as $product) {
            $off = $cached->get($product->barcode);

            if ($off !== null) {
                $this->update($product->id, $product->barcode, $off, $sequence);
            }
        }
    }

    private function update(string $productId, string $barcode, OffProduct $off, Sequence $sequence): void
    {
        DB::transaction(function () use ($productId, $barcode, $off, $sequence): void {
            $household = Household::whereKey($this->householdId)->lockForUpdate()->first();
            if ($household === null) {
                return;
            }

            $product = Product::where('household_id', $household->getKey())->whereKey($productId)->first();
            if ($product === null || $product->barcode !== $barcode || $product->off_completed_at === null) {
                return;
            }

            $remembered = $product->off_values ?? [];
            $fields = Lookup::fields($off, $remembered['locale'] ?? null);
            $values = [
                'name' => $fields['name'],
                'brand' => $fields['brand'],
                'package_description' => $fields['quantity'],
                'units_per_package' => PackageQuantity::units($fields['quantity']),
            ];

            // The units follow the package description only while the person did not change it.
            $untouched = [];
            foreach (array_keys($values) as $field) {
                $untouched[$field] = OffValues::isUntouched($product, $field);
            }
            $untouched['units_per_package'] = $untouched['units_per_package'] && $untouched['package_description'];

            $changed = false;
            foreach ($values as $field => $value) {
                // Checked under the lock: a value the person edited meanwhile is theirs.
                if ($untouched[$field] && $product->{$field} !== $value) {
                    $product->{$field} = $value;
                    $remembered[$field] = $value;
                    $changed = true;
                }
            }

            if ($product->off_shape !== $fields['shape']) {
                $product->off_shape = $fields['shape'];
                $changed = true;
            }

            if (! $changed) {
                return;
            }

            if ($product->off_values !== null) {
                $product->off_values = $remembered;
            }
            $product->seq = $sequence->next($household);
            $product->save();
        });
    }
}
