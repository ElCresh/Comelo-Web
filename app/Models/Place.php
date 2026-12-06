<?php

namespace App\Models;

use Database\Factories\PlaceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Place extends Model
{
    /** @use HasFactory<PlaceFactory> */
    use HasFactory, SoftDeletes;

    // Ids are assigned by the device.
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'household_id', 'name', 'type', 'position', 'seq'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'seq' => 'integer'];
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
