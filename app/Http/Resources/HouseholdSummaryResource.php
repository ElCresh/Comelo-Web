<?php

namespace App\Http\Resources;

use App\Models\Household;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A household as seen by the signed-in person; expects the "pivot" and "members_count"
 * that HouseholdFor loads.
 *
 * @mixin Household
 */
class HouseholdSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->pivot->role,
            'notifications_muted' => (bool) $this->pivot->notifications_muted,
            'member_count' => (int) $this->members_count,
        ];
    }
}
