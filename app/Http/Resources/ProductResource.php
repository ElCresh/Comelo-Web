<?php

namespace App\Http\Resources;

use App\Domain\PackagingShape;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product of the catalog; resolved_shape is computed, off_shape is never exposed.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'brand' => $this->brand,
            'package_description' => $this->package_description,
            'shape' => $this->shape,
            'resolved_shape' => PackagingShape::resolve($this->shape, $this->off_shape),
            'typical_shelf_life_days' => $this->typical_shelf_life_days,
            'opened_shelf_life_days' => $this->opened_shelf_life_days,
            'units_per_package' => $this->units_per_package,
        ];
    }
}
