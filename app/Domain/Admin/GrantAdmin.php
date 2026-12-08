<?php

namespace App\Domain\Admin;

use App\Models\User;

/**
 * Gives a person the administrator role.
 */
class GrantAdmin
{
    public function __invoke(User $user): void
    {
        if (! $user->is_admin) {
            $user->forceFill(['is_admin' => true])->save();
        }
    }
}
