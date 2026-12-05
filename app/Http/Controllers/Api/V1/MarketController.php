<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Market;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MarketController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'markets' => Market::all()->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'countryCode' => $m->country_code,
                'currency' => $m->currency, 'active' => (bool) $m->active,
                'taxRatePercent' => (float) $m->tax_rate_percent, 'shippingNote' => $m->shipping_note,
                'isPrimary' => (bool) $m->is_primary,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'countryCode' => ['required', 'string', 'size:2'],
            'currency' => ['required', Rule::in(['USD', 'NPR'])],
            'active' => ['sometimes', 'boolean'],
            'taxRatePercent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'shippingNote' => ['nullable', 'string', 'max:190'],
            'isPrimary' => ['sometimes', 'boolean'],
        ]);
        if ($data['isPrimary'] ?? false) {
            Market::query()->update(['is_primary' => false]);
        }
        $market = Market::create(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['countryCode' => 'country_code', 'taxRatePercent' => 'tax_rate_percent', 'shippingNote' => 'shipping_note', 'isPrimary' => 'is_primary'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['market' => ['id' => $market->id, 'name' => $market->name, 'currency' => $market->currency]], 201);
    }

    public function update(Request $request, string $storeSlug, string $marketId): JsonResponse
    {
        $market = Market::findOrFail($marketId);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'active' => ['sometimes', 'boolean'],
            'taxRatePercent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'shippingNote' => ['nullable', 'string', 'max:190'],
            'isPrimary' => ['sometimes', 'boolean'],
        ]);
        if ($data['isPrimary'] ?? false) {
            Market::query()->update(['is_primary' => false]);
        }
        $market->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['taxRatePercent' => 'tax_rate_percent', 'shippingNote' => 'shipping_note', 'isPrimary' => 'is_primary'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'id' => $market->id]);
    }

    public function destroy(string $storeSlug, string $marketId): JsonResponse
    {
        Market::findOrFail($marketId)->delete();

        return response()->json(['ok' => true, 'deleted' => $marketId]);
    }
}
