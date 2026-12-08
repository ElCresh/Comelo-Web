<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OffProduct extends Model
{
    protected $primaryKey = 'barcode';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = ['barcode', 'found', 'data', 'fetched_at'];

    protected function casts(): array
    {
        return [
            'found' => 'boolean',
            'data' => 'array',
            'overrides' => 'array',
            'reviewed_at' => 'datetime',
            'fetched_at' => 'datetime',
        ];
    }
}
