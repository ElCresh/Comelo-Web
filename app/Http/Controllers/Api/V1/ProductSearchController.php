<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\OpenFoodFacts\Client;
use App\Domain\OpenFoodFacts\OpenFoodFactsUnavailable;
use App\Exceptions\CodedHttpException;
use App\Exceptions\CodedValidationException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Products of Open Food Facts searched by name, to propose the fields of a new product.
 */
class ProductSearchController extends Controller
{
    private const MAX_RESULTS = 10;

    public function __invoke(Request $request, Client $client): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'q' => ['required', 'string', 'min:3', 'max:100'],
        ]);

        if ($validator->fails()) {
            throw CodedValidationException::withCode('invalid_data', $validator->errors()->toArray());
        }

        $locale = $request->user()->locale ?? config('app.locale');

        try {
            $results = $client->search($validator->validated()['q'], (string) $locale);
        } catch (OpenFoodFactsUnavailable) {
            throw new CodedHttpException(503, 'search_unavailable');
        }

        return new JsonResponse(['results' => array_slice($results, 0, self::MAX_RESULTS)]);
    }
}
