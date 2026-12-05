<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;

class AnalyticsController extends Controller
{
    public function summary(): JsonResponse
    {
        $summary = app(AnalyticsService::class)->summary(\App\Support\TenantContext::store());

        return response()->json(['analytics' => $summary]);
    }
}
