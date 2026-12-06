<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Households\AcceptInvitation;
use App\Domain\Households\CancelInvitation;
use App\Domain\Households\CreateInvitation;
use App\Domain\Households\HouseholdFor;
use App\Domain\Households\InvitationLookup;
use App\Domain\Households\PendingInvitations;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\OwnerRequest;
use App\Http\Resources\HouseholdSummaryResource;
use App\Http\Resources\InvitationPreviewResource;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\InvitationSummaryResource;
use App\Models\Household;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class InvitationController extends Controller
{
    public function index(OwnerRequest $request, Household $householdId, PendingInvitations $pending): AnonymousResourceCollection
    {
        return InvitationSummaryResource::collection($pending($householdId));
    }

    public function store(OwnerRequest $request, Household $householdId, CreateInvitation $create): JsonResponse
    {
        return (new InvitationResource($create($householdId, $request->user())))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(OwnerRequest $request, Household $householdId, string $invitationId, CancelInvitation $cancel): Response
    {
        $cancel($householdId, $invitationId);

        return response()->noContent();
    }

    /** Public: unknown tokens are 404, known but unusable ones are `valid: false`. */
    public function show(string $token, InvitationLookup $lookup): InvitationPreviewResource
    {
        $invitation = $lookup->find($token) ?? abort(404);

        return new InvitationPreviewResource(['invitation' => $invitation, 'valid' => $lookup->isValid($invitation)]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $accept, HouseholdFor $householdFor): HouseholdSummaryResource
    {
        $user = $request->user();
        $household = $accept($user, $token);

        return new HouseholdSummaryResource($householdFor($user, $household->getKey()));
    }
}
