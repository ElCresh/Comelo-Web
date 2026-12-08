<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Barcode;
use App\Domain\Sync\IdRegistry;
use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Product;
use App\Models\ProductAlias;
use Carbon\CarbonImmutable;

/**
 * product.create: id_conflict, invalid_barcode, invalid_data; a product with the barcode of
 * an existing product of the household is merged into it (product alias, null fields
 * filled, applied merged); otherwise the product is created.
 */
class ProductCreate implements OperationHandler
{
    public const FIELDS = [
        'barcode', 'name', 'brand', 'package_description', 'shape',
        'typical_shelf_life_days', 'opened_shelf_life_days', 'units_per_package',
    ];

    public function __construct(
        private readonly IdRegistry $ids,
        private readonly Sequence $sequence,
    ) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $id = $data['product_id'];
        $exists = Product::whereBelongsTo($household)->whereKey($id)->exists()
            || ProductAlias::where('household_id', $household->getKey())->where('old_product_id', $id)->exists();

        if ($exists || $this->ids->usedElsewhere($household, $id)) {
            return Outcome::rejected('id_conflict');
        }

        $fields = [];
        foreach (self::FIELDS as $field) {
            $fields[$field] = $data[$field] ?? null;
        }

        if ($fields['barcode'] !== null) {
            $fields['barcode'] = Barcode::forProduct($fields['barcode']);

            if ($fields['barcode'] === null) {
                return Outcome::rejected('invalid_barcode');
            }
        }

        if ($fields['barcode'] === null && $fields['name'] === null) {
            return Outcome::rejected('invalid_data');
        }

        $existing = $fields['barcode'] === null ? null
            : Product::whereBelongsTo($household)->where('barcode', $fields['barcode'])->first();

        if ($existing !== null) {
            $this->merge($household, $existing, $id, $fields, $now);

            return Outcome::applied('merged');
        }

        Product::create($fields + [
            'id' => $id,
            'household_id' => $household->getKey(),
            'seq' => $this->sequence->next($household),
        ]);

        return Outcome::applied();
    }

    /**
     * Records the alias and fills the null fields of the existing product (never overwrites).
     *
     * @param  array<string, mixed>  $fields
     */
    private function merge(Household $household, Product $existing, string $oldId, array $fields, CarbonImmutable $now): void
    {
        // The table key is (household_id, old_product_id): always an insert.
        ProductAlias::insert([
            'household_id' => $household->getKey(),
            'old_product_id' => $oldId,
            'product_id' => $existing->getKey(),
            'seq' => $this->sequence->next($household),
            'created_at' => $now,
        ]);

        foreach ($fields as $field => $value) {
            if ($existing->{$field} === null && $value !== null) {
                $existing->{$field} = $value;
            }
        }

        if ($existing->isDirty()) {
            $existing->seq = $this->sequence->next($household);
            $existing->save();
        }
    }
}
