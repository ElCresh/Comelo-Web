<?php

namespace App\Domain\Accounts;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\RecoveryCode;

/**
 * Uses a two-factor recovery code: if the person still has it, it is replaced with a new one.
 *
 * The codes are read again from the locked user row, not from the model, so two requests with
 * the same code (or a model loaded before the code was used) cannot both succeed.
 */
class ConsumeRecoveryCode
{
    public function __invoke(User $user, string $code): bool
    {
        $replaced = DB::transaction(function () use ($user, $code): ?string {
            $stored = DB::table('users')->where('id', $user->getKey())->lockForUpdate()->value('two_factor_recovery_codes');

            if ($stored === null || $code === '') {
                return null;
            }

            $encrypter = Fortify::currentEncrypter();
            $codes = json_decode($encrypter->decrypt($stored), true);

            if (! is_array($codes) || ! collect($codes)->contains(fn ($candidate) => is_string($candidate) && hash_equals($candidate, $code))) {
                return null;
            }

            $codes = array_map(fn ($candidate) => $candidate === $code ? RecoveryCode::generate() : $candidate, $codes);
            $encrypted = $encrypter->encrypt(json_encode($codes));

            DB::table('users')->where('id', $user->getKey())->update(['two_factor_recovery_codes' => $encrypted]);

            return $encrypted;
        });

        if ($replaced === null) {
            return false;
        }

        $user->forceFill(['two_factor_recovery_codes' => $replaced])->syncOriginalAttribute('two_factor_recovery_codes');

        RecoveryCodeReplaced::dispatch($user, $code);

        return true;
    }
}
