<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CampaignController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'campaigns' => Campaign::all()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'channel' => $c->channel, 'status' => $c->status,
                'budget' => (float) $c->budget, 'sessions' => $c->sessions, 'conversions' => $c->conversions,
                'attributedSales' => (float) $c->attributed_sales,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'channel' => ['required', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(['active', 'paused', 'draft'])],
            'budget' => ['sometimes', 'numeric', 'min:0'],
            'sessions' => ['sometimes', 'integer', 'min:0'],
            'conversions' => ['sometimes', 'integer', 'min:0'],
            'attributedSales' => ['sometimes', 'numeric', 'min:0'],
        ]);
        $campaign = Campaign::create(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['attributedSales' => 'attributed_sales'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['campaign' => ['id' => $campaign->id, 'name' => $campaign->name]], 201);
    }

    public function update(Request $request, string $storeSlug, string $campaignId): JsonResponse
    {
        $campaign = Campaign::findOrFail($campaignId);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:190'],
            'channel' => ['sometimes', 'string', 'max:120'],
            'status' => ['sometimes', Rule::in(['active', 'paused', 'draft'])],
            'budget' => ['sometimes', 'numeric', 'min:0'],
            'sessions' => ['sometimes', 'integer', 'min:0'],
            'conversions' => ['sometimes', 'integer', 'min:0'],
            'attributedSales' => ['sometimes', 'numeric', 'min:0'],
        ]);
        $campaign->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['attributedSales' => 'attributed_sales'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'id' => $campaign->id]);
    }

    public function destroy(string $storeSlug, string $campaignId): JsonResponse
    {
        Campaign::findOrFail($campaignId)->delete();

        return response()->json(['ok' => true, 'deleted' => $campaignId]);
    }
}
