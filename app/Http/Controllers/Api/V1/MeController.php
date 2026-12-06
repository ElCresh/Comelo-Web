<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Households\DeleteAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\DeleteAccountRequest;
use App\Http\Requests\Api\UpdateMeRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class MeController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(UpdateMeRequest $request): UserResource
    {
        $user = $request->user();
        $input = $request->validated();

        if (array_key_exists('name', $input)) {
            $user->name = $input['name'];
        }

        if (array_key_exists('email', $input)) {
            $user->email = Str::lower($input['email']);

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
        }

        $user->save();

        return new UserResource($user);
    }

    public function destroy(DeleteAccountRequest $request, DeleteAccount $deleteAccount): Response
    {
        $deleteAccount($request->user());

        return response()->noContent();
    }
}
