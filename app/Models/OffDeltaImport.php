<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A daily delta file of Open Food Facts that was read completely.
 */
class OffDeltaImport extends Model
{
    protected $primaryKey = 'file';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = ['file', 'starts_at', 'ends_at', 'imported_at', 'products_read', 'products_updated', 'products_found', 'households_queued'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'imported_at' => 'datetime',
            'products_read' => 'integer',
            'products_updated' => 'integer',
            'products_found' => 'integer',
            'households_queued' => 'integer',
        ];
    }
}
