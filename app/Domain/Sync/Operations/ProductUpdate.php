<?php

namespace App\Domain\Sync\Operations;

use App\Domain\Barcode;
use App\Domain\Sync\Outcome;
use App\Domain\Sync\Sequence;
use App\Models\Household;
use App\Models\Product;
use Carbon\CarbonImmutable;

/**
 * product.update: writes the fields present (null clears a field). Check order:
 * unknown_product, invalid_barcode (never cleared silently), barcode_in_use, invalid_data
 * (barcode and name both null); a rejection applies no field.
 *
 * The off shape is written only by the server. A changed barcode can be completed again from
 * Open Food Facts: off_completed_at and off_values go back to null.
 */
class ProductUpdate implements OperationHandler
{
    public function __construct(private readonly Sequence $sequence) {}

    public function apply(Household $household, array $data, CarbonImmutable $now): Outcome
    {
        $product = Product::whereBelongsTo($household)->find($data['product_id']);

        if ($product === null) {
            return Outcome::rejected('unknown_product');
        }

        $fields = array_intersect_key($data, array_flip(ProductCreate::FIELDS));

        if (isset($fields['barcode'])) {
            $fields['barcode'] = Barcode::forProduct($fields['barcode']);

            if ($fields['barcode'] === null) {
                return Outcome::rejected('invalid_barcode');
            }

            $inUse = Product::whereBelongsTo($household)
                ->whereKeyNot($product->getKey())
                ->where('barcode', $fields['barcode'])
                ->exists();

            if ($inUse) {
                return Outcome::rejected('barcode_in_use');
            }
        }

        $barcode = array_key_exists('barcode', $fields) ? $fields['barcode'] : $product->barcode;
        $name = array_key_exists('name', $fields) ? $fields['name'] : $product->name;

        if ($barcode === null && $name === null) {
            return Outcome::rejected('invalid_data');
        }

        if ($fields === []) {
            return Outcome::applied();
        }

        if ($barcode !== $product->barcode) {
            $fields['off_completed_at'] = null;
            $fields['off_values'] = null;
        }

        $product->forceFill($fields + ['seq' => $this->sequence->next($household)])->save();

        return Outcome::applied();
    }
}
