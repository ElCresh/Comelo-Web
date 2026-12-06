<?php

namespace App\Http\Resources;

use App\Models\ProductAlias;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductAlias
 */
class ProductAliasResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'old_product_id' => $this->old_product_id,
            'product_id' => $this->product_id,
        ];
    }
}
