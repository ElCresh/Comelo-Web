<?php

namespace App\Models;

use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    // Ids are assigned by the device.
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id', 'household_id', 'barcode', 'name', 'brand', 'package_description', 'shape', 'off_shape',
        'typical_shelf_life_days', 'opened_shelf_life_days', 'units_per_package', 'off_completed_at', 'off_values', 'seq',
    ];

    protected $hidden = ['off_values'];

    protected function casts(): array
    {
        return [
            'typical_shelf_life_days' => 'integer',
            'opened_shelf_life_days' => 'integer',
            'units_per_package' => 'integer',
            'off_completed_at' => 'datetime',
            'off_values' => 'array',
            'seq' => 'integer',
        ];
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
