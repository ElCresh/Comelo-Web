<?php

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Item
 */
class ItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'place_id' => $this->place_id,
            'count' => $this->count,
            'expiry_date' => $this->expiry_date,
            'expiry_month_only' => $this->expiry_month_only,
            'opened_on' => $this->opened_on,
            'opened_shelf_life_days' => $this->opened_shelf_life_days,
            'closed' => $this->closed_at !== null,
            'counts_pieces' => $this->counts_pieces,
            'created_at' => $this->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
