<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAlias extends Model
{
    public $incrementing = false;

    public const UPDATED_AT = null;

    // Table key is (household_id, old_product_id); rows are written by insert, not find().
    protected $primaryKey = 'old_product_id';

    protected $keyType = 'string';

    protected $fillable = ['household_id', 'old_product_id', 'product_id', 'seq'];

    protected function casts(): array
    {
        return ['seq' => 'integer'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
