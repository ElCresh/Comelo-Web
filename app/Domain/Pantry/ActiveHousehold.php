<?php

namespace App\Domain\Pantry;

use App\Models\Household;
use App\Models\User;

/**
 * The household a person sees on the web: the one they used last, else the first they joined.
 *
 * It is kept in users.web_household_id, outside the contract: the apps keep their own active
 * household on the device.
 */
class ActiveHousehold
{
    /**
     * The remembered household while the person is still a member and it is not deleted, else
     * the first by joined_at; null when they belong to none. A stale memory is forgotten.
     */
    public function for(User $user): ?Household
    {
        $remembered = $user->web_household_id;

        if ($remembered !== null) {
            $household = $user->households()->whereKey($remembered)->first();

            if ($household !== null) {
                return $household;
            }

            $this->forget($user);
        }

        return $user->households()
            ->orderBy('household_members.joined_at')
            ->orderBy('households.id')
            ->first();
    }

    /**
     * Remembers the household the person is using.
     */
    public function remember(User $user, Household $household): void
    {
        if ($user->web_household_id === $household->getKey()) {
            return;
        }

        $user->forceFill(['web_household_id' => $household->getKey()])->save();
    }

    private function forget(User $user): void
    {
        $user->forceFill(['web_household_id' => null])->save();
    }
}
