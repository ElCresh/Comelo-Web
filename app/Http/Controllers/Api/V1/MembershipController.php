<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Households\HouseholdFor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\MembershipUpdateRequest;
use App\Http\Resources\HouseholdSummaryResource;
use App\Models\Household;

class MembershipController extends Controller
{
    public function update(MembershipUpdateRequest $request, Household $householdId, HouseholdFor $householdFor): HouseholdSummaryResource
    {
        $user = $request->user();

        $user->households()->updateExistingPivot($householdId->getKey(), [
            'notifications_muted' => $request->validated('notifications_muted'),
        ]);

        return new HouseholdSummaryResource($householdFor($user, $householdId->getKey()));
    }
}
