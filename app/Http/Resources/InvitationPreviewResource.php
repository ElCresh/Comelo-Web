<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Preview of an invitation; expects ['invitation' => HouseholdInvitation (with household), 'valid' => bool].
 */
class InvitationPreviewResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $invitation = $this->resource['invitation'];

        return [
            'household_name' => $invitation->household->name,
            'invited_by' => $invitation->creator?->name,
            'valid' => $this->resource['valid'],
        ];
    }
}
