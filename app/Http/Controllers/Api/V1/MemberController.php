<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Households\RemoveMemberAs;
use App\Http\Controllers\Controller;
use App\Http\Resources\MemberResource;
use App\Models\Household;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class MemberController extends Controller
{
    public function index(Household $householdId): AnonymousResourceCollection
    {
        $members = $householdId->members()->orderByPivot('joined_at')->orderBy('users.id')->get();

        return MemberResource::collection($members);
    }

    public function destroy(Request $request, Household $householdId, int $userId, RemoveMemberAs $removeMember): Response
    {
        $removeMember($householdId, $request->user(), $userId);

        return response()->noContent();
    }
}
