<?php

namespace App\Domain\Households;

use App\Models\Household;
use Illuminate\Support\Facades\DB;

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
            Household::whereKey($household->getKey())->lockForUpdate()->first();

            $members = DB::table('household_members')->where('household_id', $household->getKey());

            (clone $members)->where('user_id', $fromUserId)->update(['role' => 'member']);
            (clone $members)->where('user_id', $toUserId)->update(['role' => 'owner']);
        });
    }
}
