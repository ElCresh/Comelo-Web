<?php

namespace App\Domain\Households;

use App\Models\Household;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Removes a person from a household (they leave or are removed).
 *
 * If the owner goes, the role passes to the member with the oldest joined_at (ties: lowest
 * user id); if nobody is left, the household is deleted.
 */
class RemoveMember
{
    public function __construct(private readonly DeleteHousehold $deleteHousehold) {}

    /**
     * @param  (Closure(): void)|null  $check  runs under the household lock before anything
     *                                         changes; it throws to refuse the removal
     */
    public function __invoke(Household $household, User $member, ?Closure $check = null): void
    {
        DB::transaction(function () use ($household, $member, $check): void {
            // Serializes with other changes of the same household.
            Household::withTrashed()->whereKey($household->getKey())->lockForUpdate()->first();

            if ($check !== null) {
                $check();
            }

            $wasOwner = DB::table('household_members')
                ->where('household_id', $household->getKey())
                ->where('user_id', $member->getKey())
                ->value('role') === 'owner';

            DB::table('household_members')
                ->where('household_id', $household->getKey())
                ->where('user_id', $member->getKey())
                ->delete();

            if (! $wasOwner) {
                return;
            }

            $successor = DB::table('household_members')
                ->where('household_id', $household->getKey())
                ->orderBy('joined_at')
                ->orderBy('user_id')
                ->first();

            if ($successor === null) {
                ($this->deleteHousehold)($household);

                return;
            }

            DB::table('household_members')
                ->where('household_id', $household->getKey())
                ->where('user_id', $successor->user_id)
                ->update(['role' => 'owner']);
        });
    }
}
