<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Accounts\IssueToken;
use App\Domain\Accounts\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegisterRequest;
use App\Http\Requests\Api\TokenRequest;
use App\Http\Resources\UserResource;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(RegisterRequest $request, RegisterUser $registerUser): JsonResponse
    {
        $input = $request->validated();

        $user = $registerUser($input, App::getLocale(), $input['invitation_token'] ?? null);

        event(new Registered($user));

        return response()->json([
            'token' => $user->createToken($input['device_name'])->plainTextToken,
            'user' => new UserResource($user),
        ], 201);
    }

    public function store(TokenRequest $request, IssueToken $issueToken): JsonResponse
    {
        $issued = $issueToken($request->validated());

        return response()->json([
            'token' => $issued->plainTextToken,
            'user' => new UserResource($issued->user),
        ]);
    }

    public function destroy(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();

        // Requests authenticated by the web session carry no token to revoke.
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }
}
