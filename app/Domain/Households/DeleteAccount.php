<?php

namespace App\Domain\Households;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Deletes an account: the owner rules apply to each household of the person, tokens are
 * revoked, and past operations and invitations keep their rows with the user set to null.
 */
class DeleteAccount
{
    public function __construct(private readonly RemoveMember $removeMember) {}

    public function __invoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            foreach ($user->households()->get() as $household) {
                ($this->removeMember)($household, $user);
            }

            $user->tokens()->delete();
            $user->delete();
        });
    }
}
