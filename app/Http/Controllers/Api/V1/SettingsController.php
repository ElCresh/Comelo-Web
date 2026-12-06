<?php

namespace App\Http\Controllers\Api\V1;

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
        $user->forceFill(Arr::only($request->validated(), [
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
