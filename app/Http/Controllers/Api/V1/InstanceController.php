<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class InstanceController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'registration_open' => (bool) config('entro.registration_open'),
            'version' => (string) config('entro.version'),
            'source_url' => (string) config('entro.source_url'),
        ]);
    }
}
