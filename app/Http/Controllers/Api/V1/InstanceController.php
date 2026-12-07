<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class InstanceController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'registration_open' => (bool) config('comelo.registration_open'),
            'version' => (string) config('comelo.version'),
            'source_url' => (string) config('comelo.source_url'),
        ]);
    }
}
