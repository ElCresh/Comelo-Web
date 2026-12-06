<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class HouseholdMember extends Pivot
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'household_members';

    protected function casts(): array
    {
        return [
            'notifications_muted' => 'boolean',
            'joined_at' => 'datetime',
        ];
    }
}
