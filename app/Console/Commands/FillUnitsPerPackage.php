<?php

namespace App\Console\Commands;

use App\Domain\PackageQuantity;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FillUnitsPerPackage extends Command
{
    protected $signature = 'comelo:fill-units-per-package';

    protected $description = 'Fill the pieces per package of existing products whose package description is an "N x Q" multipack';

    /**
     * Like the completion from Open Food Facts, the fill is a change of the server: each
     * product takes a new seq, so devices receive it with their next sync, and nothing is
     * recorded in operations. Only products with no value are filled, so a second run, or a
     * product the person set to 1, is left alone.
     */
    public function handle(Sequence $sequence): int
    {
        $filled = 0;

        Household::query()
            ->whereIn('id', Product::query()
                ->whereNull('units_per_package')
                ->whereNotNull('package_description')
                ->select('household_id'))
            ->chunkById(100, function ($households) use ($sequence, &$filled) {
                foreach ($households as $household) {
                    $filled += $this->fillHousehold($household->getKey(), $sequence);
                }
            });

        $this->info("Filled units per package on {$filled} product(s).");

        return self::SUCCESS;
    }

    private function fillHousehold(string $householdId, Sequence $sequence): int
    {
        return DB::transaction(function () use ($householdId, $sequence): int {
            $household = Household::whereKey($householdId)->lockForUpdate()->first();
            if ($household === null) {
                return 0;
            }

            // Read under the lock: a sync that changed a product meanwhile has finished.
            $filled = 0;
            $products = Product::where('household_id', $householdId)
                ->whereNull('units_per_package')
                ->whereNotNull('package_description')
                ->orderBy('id')
                ->get();

            foreach ($products as $product) {
                $units = PackageQuantity::units($product->package_description);
                if ($units === null) {
                    continue;
                }

                $product->units_per_package = $units;
                $product->seq = $sequence->next($household);
                $product->save();
                $filled++;
            }

            return $filled;
        });
    }
}
