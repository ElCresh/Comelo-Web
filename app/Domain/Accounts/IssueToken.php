<?php

namespace App\Domain\Accounts;

use App\Exceptions\CodedValidationException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

/**
 * Signs a person in from a device: checks the credentials and, when two-factor
 * authentication is on, a code from the authenticator app or a recovery code.
 */
class IssueToken
{
    public function __construct(private readonly TwoFactorAuthenticationProvider $twoFactor) {}

    /**
     * @param  array{email: string, password: string, device_name: string, two_factor_code?: string}  $input
     *
     * @throws ValidationException
     */
    public function __invoke(array $input): IssuedToken
    {
        $user = User::where('email', Str::lower($input['email']))->first();

        if ($user === null || ! Hash::check($input['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('comelo.auth.failed')]);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $this->checkTwoFactorCode($user, $input['two_factor_code'] ?? null);
        }

        return new IssuedToken($user, $user->createToken($input['device_name'])->plainTextToken);
    }

    /**
     * @throws ValidationException
     */
    private function checkTwoFactorCode(User $user, ?string $code): void
    {
        if ($code === null || trim($code) === '') {
            throw CodedValidationException::withCode('two_factor_required', [
                'two_factor_code' => __('comelo.auth.two_factor_code_required'),
            ]);
        }

        $code = trim($code);

        // A recovery code can be used once, as on the web challenge page.
        $recoveryCodes = $user->two_factor_recovery_codes === null ? [] : $user->recoveryCodes();
        $recoveryCode = collect($recoveryCodes)->first(fn (string $candidate) => hash_equals($candidate, $code));

        if ($recoveryCode !== null) {
            $user->replaceRecoveryCode($recoveryCode);

            return;
        }

        if (ctype_digit($code) && $this->twoFactor->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code)) {
            return;
        }

        throw ValidationException::withMessages(['two_factor_code' => __('comelo.auth.two_factor_code_invalid')]);
    }
}
