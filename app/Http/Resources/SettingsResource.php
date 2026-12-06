<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The personal settings of a person (hidden from the model's default serialization).
 *
 * @mixin User
 */
class SettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'showcase_threshold_days' => (int) $this->showcase_threshold_days,
            'notifications_enabled' => (bool) $this->notifications_enabled,
            'notification_time' => $this->notification_time,
            'notification_scope' => $this->notification_scope,
            'appearance' => $this->appearance,
        ];
    }
}
