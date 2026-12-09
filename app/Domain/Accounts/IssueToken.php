<?php

namespace App\Domain\Accounts;

use App\Exceptions\CodedValidationException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Throwable;

/**
 * Signs a person in from a device: checks the credentials and, when two-factor
 * authentication is on, a code from the authenticator app or a recovery code.
 */
class IssueToken
{
    /**
     * Dummy hashes by hashing settings, kept for the life of the process.
     *
     * @var array<string, string>
     */
    private static array $dummyHashes = [];

    public function __construct(
        private readonly TwoFactorAuthenticationProvider $twoFactor,
        private readonly ConsumeRecoveryCode $consumeRecoveryCode,
        private readonly Timebox $timebox,
    ) {}

    /**
     * @param  array{email: string, password: string, device_name: string, two_factor_code?: string}  $input
     *
     * @throws ValidationException
     */
    public function __invoke(array $input): IssuedToken
    {
        // A failed check lasts at least as long as on the web login (SessionGuard and Fortify use the
        // same Timebox), and an unknown email still costs a password check: the response time
        // does not tell whether the email is registered.
        $user = $this->timebox->call(function (Timebox $timebox) use ($input): User {
            $user = User::where('email', Str::lower($input['email']))->first();
            $passwordMatches = Hash::check($input['password'], $user === null ? $this->dummyHash() : $user->password);

            if ($user === null || ! $passwordMatches) {
                throw ValidationException::withMessages(['email' => __('comelo.auth.failed')]);
            }

            $timebox->returnEarly();

            return $user;
        }, config('auth.timebox_duration', 200000));

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $this->checkTwoFactorCode($user, $input['two_factor_code'] ?? null);
        }

        return new IssuedToken($user, $user->createToken($input['device_name'])->plainTextToken);
    }

    /**
     * A hash of a random password, made with the hashing settings of real passwords (algorithm and
     * cost): computed once and kept in the cache, so that the unknown-email path does not pay for
     * making it; the process keeps it too, for a cache that is down or does not outlive a request.
     */
    private function dummyHash(): string
    {
        $key = 'comelo.auth.dummy_hash.'.md5((string) json_encode(config('hashing')));

        if (isset(self::$dummyHashes[$key])) {
            return self::$dummyHashes[$key];
        }

        try {
            $hash = Cache::rememberForever($key, fn () => Hash::make(Str::random(40)));
        } catch (Throwable) {
            $hash = Hash::make(Str::random(40));
        }

        return self::$dummyHashes[$key] = $hash;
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

        // A recovery code can be used once, as on the web challenge page. Six digits are a code
        // from the authenticator app, never a recovery code: no need to lock the user for them.
        $appCode = strlen($code) === 6 && ctype_digit($code);

        if (! $appCode && ($this->consumeRecoveryCode)($user, $code)) {
            return;
        }

        if (ctype_digit($code) && $this->twoFactor->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code)) {
            return;
        }

        throw ValidationException::withMessages(['two_factor_code' => __('comelo.auth.two_factor_code_invalid')]);
    }
}
