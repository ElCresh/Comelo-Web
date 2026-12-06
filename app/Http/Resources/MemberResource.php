<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * A member of a household; expects the membership in "pivot".
 *
 * @mixin User
 */
class MemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->id,
            'name' => $this->name,
            'role' => $this->pivot->role,
            'joined_at' => Carbon::parse($this->pivot->joined_at)->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
