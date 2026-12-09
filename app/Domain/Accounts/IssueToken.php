<?php

namespace App\Domain\Accounts;

use App\Exceptions\CodedValidationException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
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
    public function __construct(
        private readonly TwoFactorAuthenticationProvider $twoFactor,
        private readonly ConsumeRecoveryCode $consumeRecoveryCode,
    ) {}

    /**
     * @param  array{email: string, password: string, device_name: string, two_factor_code?: string}  $input
     *
     * @throws ValidationException
     */
    public function __invoke(array $input): IssuedToken
    {
        $user = User::where('email', Str::lower($input['email']))->first();

        // An unknown email still costs a password check, so the response time does not tell
        // whether the email is registered.
        $passwordMatches = Hash::check($input['password'], $user === null ? $this->dummyHash() : $user->password);

        if ($user === null || ! $passwordMatches) {
            throw ValidationException::withMessages(['email' => __('comelo.auth.failed')]);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $this->checkTwoFactorCode($user, $input['two_factor_code'] ?? null);
        }

        return new IssuedToken($user, $user->createToken($input['device_name'])->plainTextToken);
    }

    /**
     * A hash of a random password, made with the hashing settings of real passwords (algorithm and
     * cost): computed once and kept, so that the unknown-email path does not pay for making it.
     */
    private function dummyHash(): string
    {
        $key = 'comelo.auth.dummy_hash.'.md5((string) json_encode(config('hashing')));

        return Cache::rememberForever($key, fn () => Hash::make(Str::random(40)));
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
        if (($this->consumeRecoveryCode)($user, $code)) {
            return;
        }

        if (ctype_digit($code) && $this->twoFactor->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code)) {
            return;
        }

        throw ValidationException::withMessages(['two_factor_code' => __('comelo.auth.two_factor_code_invalid')]);
    }
}
