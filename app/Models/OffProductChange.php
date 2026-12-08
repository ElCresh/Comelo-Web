<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A change of one field of a cached Open Food Facts product, with the values of Open Food Facts
 * (corrections are not part of it).
 */
class OffProductChange extends Model
{
    public $timestamps = false;

    protected $fillable = ['barcode', 'field', 'old_value', 'new_value', 'source', 'off_modified_at', 'recorded_at'];

    protected function casts(): array
    {
        return [
            'off_modified_at' => 'datetime',
            'recorded_at' => 'datetime',
        ];
    }
}
