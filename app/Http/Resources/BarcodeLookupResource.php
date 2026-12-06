<?php

namespace App\Http\Resources;

use App\Domain\OpenFoodFacts\Lookup;
use App\Models\OffProduct;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OffProduct
 */
class BarcodeLookupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $fields = Lookup::fields($this->resource);

        return [
            'barcode' => $this->barcode,
            'found' => $this->found,
            'name' => $fields['name'],
            'brand' => $fields['brand'],
            'quantity' => $fields['quantity'],
            'shape' => $fields['shape'],
            'categories' => $fields['categories'],
        ];
    }
}
