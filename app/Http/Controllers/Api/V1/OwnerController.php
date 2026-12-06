<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Households\HouseholdFor;
use App\Domain\Households\TransferOwnership;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\OwnerTransferRequest;
use App\Http\Resources\HouseholdSummaryResource;
use App\Models\Household;

class OwnerController extends Controller
{
    public function store(OwnerTransferRequest $request, Household $householdId, TransferOwnership $transfer, HouseholdFor $householdFor): HouseholdSummaryResource
    {
        $user = $request->user();

        $transfer($householdId, $user->getKey(), $request->validated('user_id'));

        return new HouseholdSummaryResource($householdFor($user, $householdId->getKey()));
    }
}
