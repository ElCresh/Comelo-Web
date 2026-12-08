<?php

namespace App\Models;

use App\Casts\DateString;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory;

    // Ids are assigned by the device. created_at is set explicitly by the domain
    // (receipt time of the creating operation); Eloquent keeps a value that is already set.
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id', 'household_id', 'product_id', 'place_id', 'count', 'expiry_date', 'expiry_month_only',
        'opened_on', 'opened_shelf_life_days', 'counts_pieces', 'closed_at', 'created_at', 'updated_at', 'seq',
    ];

    protected function casts(): array
    {
        return [
            'count' => 'integer',
            'expiry_date' => DateString::class,
            'expiry_month_only' => 'boolean',
            'opened_on' => DateString::class,
            'opened_shelf_life_days' => 'integer',
            'counts_pieces' => 'boolean',
            'closed_at' => 'datetime',
            'seq' => 'integer',
        ];
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Place, $this> */
    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
