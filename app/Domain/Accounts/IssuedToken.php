<?php

namespace App\Domain\Accounts;

use App\Models\User;

/**
 * A personal access token just created for a device; the plain text is shown only once.
 */
final class IssuedToken
{
    public function __construct(
        public readonly User $user,
        public readonly string $plainTextToken,
    ) {}
}
