<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DiscountController extends Controller
{
    public function __construct(private CartService $cart) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'discounts' => Discount::all()->map(fn ($d) => [
                'id' => $d->id, 'code' => $d->code, 'title' => $d->title, 'type' => $d->type,
                'value' => (float) $d->value, 'minSubtotal' => (float) $d->min_subtotal,
                'usageCount' => $d->usage_count, 'active' => (bool) $d->active,
                'endsAt' => $d->ends_at?->toISOString(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60'],
            'title' => ['nullable', 'string', 'max:190'],
            'type' => ['required', Rule::in(Discount::TYPES)],
            'value' => ['required', 'numeric', 'min:0'],
            'minSubtotal' => ['sometimes', 'numeric', 'min:0'],
            'endsAt' => ['nullable', 'date'],
        ]);
        if (Discount::where('code', strtoupper($data['code']))->exists()) {
            return response()->json(['error' => "Code {$data['code']} already exists in this store."], 409);
        }
        $discount = Discount::create([
            'code' => strtoupper($data['code']),
            'title' => $data['title'] ?? null,
            'type' => $data['type'],
            'value' => $data['value'],
            'min_subtotal' => $data['minSubtotal'] ?? 0,
            'ends_at' => $data['endsAt'] ?? null,
            'active' => true,
        ]);

        return response()->json(['discount' => ['id' => $discount->id, 'code' => $discount->code, 'type' => $discount->type, 'value' => (float) $discount->value]], 201);
    }

    public function update(Request $request, string $storeSlug, string $discountId): JsonResponse
    {
        $discount = Discount::findOrFail($discountId);
        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:190'],
            'type' => ['sometimes', Rule::in(Discount::TYPES)],
            'value' => ['sometimes', 'numeric', 'min:0'],
            'minSubtotal' => ['sometimes', 'numeric', 'min:0'],
            'active' => ['sometimes', 'boolean'],
            'endsAt' => ['sometimes', 'nullable', 'date'],
        ]);
        $discount->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['minSubtotal' => 'min_subtotal', 'endsAt' => 'ends_at'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'active' => (bool) $discount->refresh()->active]);
    }

    public function destroy(string $storeSlug, string $discountId): JsonResponse
    {
        Discount::findOrFail($discountId)->delete();

        return response()->json(['ok' => true, 'deleted' => $discountId]);
    }

    /** Validate a code against a subtotal — same errors the storefront shows. */
    public function validate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60'],
            'subtotal' => ['required', 'numeric', 'min:0'],
        ]);
        $store = \App\Support\TenantContext::store();
        $result = $this->cart->calculate(
            [['price' => $data['subtotal'], 'qty' => 1, 'chargeTax' => false]],
            Discount::all(),
            $data['code'],
            'standard',
            0,
            (float) $store->free_shipping_threshold,
            $store->currency
        );

        return response()->json([
            'valid' => $result['discountError'] === null,
            'discountError' => $result['discountError'],
            'appliedDiscount' => $result['appliedDiscount'],
            'discountAmount' => $result['discountAmount'],
        ]);
    }
}
