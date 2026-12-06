<?php

namespace App\Http\Resources;

use App\Models\HouseholdInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A newly created invitation; expects ['invitation' => HouseholdInvitation, 'token' => string].
 * The token and link exist only in this response.
 */
class InvitationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var HouseholdInvitation $invitation */
        $invitation = $this->resource['invitation'];
        $token = $this->resource['token'];

        return [
            'id' => $invitation->id,
            'url' => rtrim(config('app.url'), '/').'/invite/'.$token,
            'token' => $token,
            'expires_at' => $invitation->expires_at->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
