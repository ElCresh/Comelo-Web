<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\TimeZones;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ReplaceSettingsRequest;
use App\Http\Resources\SettingsResource;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class SettingsController extends Controller
{
    public function show(Request $request): SettingsResource
    {
        return new SettingsResource($request->user());
    }

    public function update(ReplaceSettingsRequest $request): SettingsResource
    {
        $user = $request->user();
        // Only the settings columns, whatever the schema allows in the future.
        $settings = $request->validated();
        // A legacy name is stored under its current one.
        $settings['timezone'] = (new TimeZones)->canonical($settings['timezone']);

        $user->forceFill(Arr::only($settings, [
            'locale',
            'timezone',
            'showcase_threshold_days',
            'notifications_enabled',
            'notification_time',
            'notification_scope',
            'appearance',
        ]))->save();

        return new SettingsResource($user);
    }
}
