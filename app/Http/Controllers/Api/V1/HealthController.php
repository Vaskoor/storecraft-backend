<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'geminiConfigured' => \App\Services\AgentService::configured(),
            'service' => 'storecraft-backend',
            'version' => '1.0.0',
            'time' => now()->toISOString(),
        ]);
    }
}
