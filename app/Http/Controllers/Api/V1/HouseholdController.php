<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Households\CreateHousehold;
use App\Domain\Households\DeleteHousehold;
use App\Domain\Households\HouseholdFor;
use App\Domain\Households\RenameHousehold;
use App\Exceptions\CodedHttpException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\HouseholdCreateRequest;
use App\Http\Requests\Api\HouseholdUpdateRequest;
use App\Http\Resources\HouseholdSummaryResource;
use App\Models\Household;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

class HouseholdController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $households = $request->user()->households()->withCount('members')->orderBy('households.name')->orderBy('households.id')->get();

        return HouseholdSummaryResource::collection($households);
    }

    public function store(HouseholdCreateRequest $request, CreateHousehold $createHousehold, HouseholdFor $householdFor): JsonResponse
    {
        $household = $createHousehold($request->user(), $request->validated('name'), App::getLocale());

        return (new HouseholdSummaryResource($householdFor($request->user(), $household->getKey())))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Household $householdId): HouseholdSummaryResource
    {
        return new HouseholdSummaryResource($householdId);
    }

    public function update(HouseholdUpdateRequest $request, Household $householdId, RenameHousehold $rename): HouseholdSummaryResource
    {
        $rename($householdId, $request->validated('name'));

        return new HouseholdSummaryResource($householdId);
    }

    public function destroy(Household $householdId, DeleteHousehold $delete): Response
    {
        if ($householdId->pivot->role !== 'owner') {
            throw new CodedHttpException(403, 'forbidden');
        }

        $delete($householdId);

        return response()->noContent();
    }
}
