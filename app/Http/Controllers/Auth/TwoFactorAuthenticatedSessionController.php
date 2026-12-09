<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Accounts\ConsumeRecoveryCode;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController as FortifyController;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;

/**
 * Fortify's two-factor challenge, with the recovery code used under a lock of the user row:
 * Fortify replaces the code found in the model loaded by the request, so two requests with
 * the same code could both sign in.
 */
class TwoFactorAuthenticatedSessionController extends FortifyController
{
    public function store(TwoFactorLoginRequest $request)
    {
        $user = $request->challengedUser();

        if ($code = $request->validRecoveryCode()) {
            if (! app(ConsumeRecoveryCode::class)($user, $code)) {
                event(new TwoFactorAuthenticationFailed($user));

                return app(FailedTwoFactorLoginResponse::class)->toResponse($request);
            }
        } elseif (! $request->hasValidCode()) {
            event(new TwoFactorAuthenticationFailed($user));

            return app(FailedTwoFactorLoginResponse::class)->toResponse($request);
        }

        event(new ValidTwoFactorAuthenticationCodeProvided($user));

        $this->guard->login($user, $request->remember());

        $request->session()->regenerate();

        return app(TwoFactorLoginResponse::class);
    }
}
