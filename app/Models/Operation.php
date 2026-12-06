<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Operation extends Model
{
    // Ids are assigned by the device.
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id', 'household_id', 'user_id', 'type', 'data', 'occurred_at', 'received_at',
        'status', 'reason', 'applied_count',
    ];

    protected function casts(): array
    {
        return [
            // As sent by the device: JSON objects stay objects, so "{}" is stored as "{}".
            'data' => 'object',
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
            'applied_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
