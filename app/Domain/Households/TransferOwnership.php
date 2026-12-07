<?php

namespace App\Domain\Households;

use App\Models\Household;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Hands the owner role to another member; the previous owner becomes a member.
 */
class TransferOwnership
{
    public function __invoke(Household $household, int $fromUserId, int $toUserId): void
    {
        if ($fromUserId === $toUserId) {
            return;
        }

        DB::transaction(function () use ($household, $fromUserId, $toUserId): void {
            Household::whereKey($household->getKey())->lockForUpdate()->firstOrFail();

            $members = DB::table('household_members')->where('household_id', $household->getKey());

            // Re-read the roles under the lock: the request was validated before it.
            if ((clone $members)->where('user_id', $fromUserId)->value('role') !== 'owner') {
                throw (new ModelNotFoundException)->setModel(Household::class, [$household->getKey()]);
            }

            if (! (clone $members)->where('user_id', $toUserId)->exists()) {
                throw ValidationException::withMessages(['user_id' => __('comelo.households.not_a_member')]);
            }

            (clone $members)->where('user_id', $fromUserId)->update(['role' => 'member']);
            (clone $members)->where('user_id', $toUserId)->update(['role' => 'owner']);
        });
    }
}
