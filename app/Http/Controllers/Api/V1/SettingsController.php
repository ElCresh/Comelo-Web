<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ReplaceSettingsRequest;
use App\Http\Resources\SettingsResource;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function show(Request $request): SettingsResource
    {
        return new SettingsResource($request->user());
    }

    public function update(ReplaceSettingsRequest $request): SettingsResource
    {
        $user = $request->user();
        $user->forceFill($request->validated())->save();

        return new SettingsResource($user);
    }
}
