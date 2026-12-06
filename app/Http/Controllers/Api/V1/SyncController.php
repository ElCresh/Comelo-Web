<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Sync\Snapshot;
use App\Domain\Sync\SyncHousehold;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SyncRequest;
use App\Http\Resources\ItemResource;
use App\Http\Resources\PlaceResource;
use App\Http\Resources\ProductAliasResource;
use App\Http\Resources\ProductResource;
use App\Models\Household;
use Illuminate\Http\JsonResponse;

class SyncController extends Controller
{
    public function sync(SyncRequest $request, Household $householdId, SyncHousehold $sync): JsonResponse
    {
        $response = $sync($householdId, $request->user(), $request->cursor(), $request->operations());
        $changes = $response['changes'];

        return new JsonResponse([
            'results' => $response['results'],
            'changes' => [
                'places' => PlaceResource::collection($changes['places'])->resolve($request),
                'products' => ProductResource::collection($changes['products'])->resolve($request),
                'items' => ItemResource::collection($changes['items'])->resolve($request),
                'product_aliases' => ProductAliasResource::collection($changes['product_aliases'])->resolve($request),
                'deleted' => ['places' => $changes['deleted_places']],
            ],
            'cursor' => $response['cursor'],
        ]);
    }

    public function snapshot(Household $householdId, Snapshot $snapshot): JsonResponse
    {
        $state = $snapshot->read($householdId);
        $request = request();

        return new JsonResponse([
            'cursor' => $state['cursor'],
            'places' => PlaceResource::collection($state['places'])->resolve($request),
            'products' => ProductResource::collection($state['products'])->resolve($request),
            'items' => ItemResource::collection($state['items'])->resolve($request),
            'product_aliases' => ProductAliasResource::collection($state['product_aliases'])->resolve($request),
        ]);
    }
}
