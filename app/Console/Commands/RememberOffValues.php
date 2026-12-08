<?php

namespace App\Console\Commands;

use App\Domain\OpenFoodFacts\OffValues;
use App\Domain\OpenFoodFacts\PropagateOffProducts;
use App\Models\Household;
use App\Models\OffProduct;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class RememberOffValues extends Command
{
    protected $signature = 'comelo:off-remember-values';

    protected $description = 'Remember the Open Food Facts values of the products completed before they were kept';

    /**
     * Applies the rule of the completion to the products it already completed: the fields equal
     * to the current effective values are remembered, trying for the name the language of the
     * owner of the household, then it, en, es. Nothing else changes: not seq, not operations,
     * since off_values is not data of the devices. Only products without remembered values are
     * read, so a second run changes nothing. A value received before an administrator corrected
     * it is remembered too, and the codes with corrections are then propagated, so those
     * products receive the corrected value.
     */
    public function handle(): int
    {
        $remembered = 0;
        $corrected = [];

        Household::query()
            ->whereIn('id', $this->pending()->select('household_id'))
            ->chunkById(100, function ($households) use (&$remembered, &$corrected) {
                foreach ($households as $household) {
                    $remembered += $this->rememberHousehold($household, $corrected);
                }
            });

        PropagateOffProducts::dispatchForBarcodes(array_map('strval', array_keys($corrected)));

        $this->info("Remembered Open Food Facts values on {$remembered} product(s).");

        return self::SUCCESS;
    }

    /**
     * @return Builder<Product>
     */
    private function pending(): Builder
    {
        return Product::query()->whereNotNull('off_completed_at')->whereNull('off_values')->whereNotNull('barcode');
    }

    /**
     * @param  array<string, true>  $corrected  Filled with the codes remembered that have corrections.
     */
    private function rememberHousehold(Household $household, array &$corrected): int
    {
        $ownerLocale = DB::table('household_members')
            ->join('users', 'users.id', '=', 'household_members.user_id')
            ->where('household_members.household_id', $household->getKey())
            ->where('household_members.role', 'owner')
            ->value('users.locale');
        $locales = array_values(array_filter([$ownerLocale, 'it', 'en', 'es']));

        return DB::transaction(function () use ($household, $locales, &$corrected): int {
            // Under the lock, like the completion: a sync that changed a product has finished.
            Household::whereKey($household->getKey())->lockForUpdate()->first();

            $remembered = 0;
            $products = $this->pending()->where('household_id', $household->getKey())->orderBy('id')->get();
            $offProducts = OffProduct::whereIn('barcode', $products->pluck('barcode'))->get()->keyBy('barcode');

            foreach ($products as $product) {
                $off = $offProducts->get($product->barcode);
                $values = $off === null ? null : OffValues::remember($product, $off, $locales);
                if ($values === null) {
                    continue;
                }

                // Not through the model: updated_at and seq stay as they are.
                Product::whereKey($product->getKey())->toBase()->update(['off_values' => json_encode($values)]);
                $remembered++;

                if ($off->overrides !== null && $off->overrides !== []) {
                    $corrected[$product->barcode] = true;
                }
            }

            return $remembered;
        });
    }
}
