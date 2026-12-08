<?php

namespace App\Domain\Admin;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes the administrator role away, unless the person is the last administrator.
 */
class RevokeAdmin
{
    /**
     * @throws LastAdmin
     */
    public function __invoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            // Locking the administrators serializes concurrent revokes, and the state is read from
            // the database, not from the (possibly stale) model.
            $adminIds = User::where('is_admin', true)->lockForUpdate()->pluck('id');

            if (! $adminIds->contains($user->id)) {
                return;
            }

            if ($adminIds->count() <= 1) {
                throw new LastAdmin;
            }

            $user->forceFill(['is_admin' => false])->save();
        });
    }
}
