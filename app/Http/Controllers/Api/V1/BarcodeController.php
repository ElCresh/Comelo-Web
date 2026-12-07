<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Barcode;
use App\Domain\OpenFoodFacts\Lookup;
use App\Domain\OpenFoodFacts\OpenFoodFactsUnavailable;
use App\Exceptions\CodedHttpException;
use App\Exceptions\CodedValidationException;
use App\Http\Controllers\Controller;
use App\Http\Resources\BarcodeLookupResource;
use Illuminate\Http\JsonResponse;

class BarcodeController extends Controller
{
    public function show(string $code, Lookup $lookup): JsonResponse
    {
        $classified = Barcode::classify($code);

        if ($classified['normalized'] === null) {
            throw CodedValidationException::withCode('invalid_barcode', ['code' => __('comelo.errors.invalid_barcode')]);
        }

        if ($classified['restricted']) {
            throw CodedValidationException::withCode('restricted_barcode', ['code' => __('comelo.errors.restricted_barcode')]);
        }

        try {
            // A lookup is never a 201, even when it just created the cache row.
            return (new BarcodeLookupResource($lookup->find($classified['normalized'])))->response()->setStatusCode(200);
        } catch (OpenFoodFactsUnavailable) {
            throw new CodedHttpException(503, 'lookup_unavailable');
        }
    }
}
