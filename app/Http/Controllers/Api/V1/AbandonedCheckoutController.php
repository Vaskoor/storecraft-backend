<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AbandonedCheckout;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AbandonedCheckoutController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'abandonedCheckouts' => AbandonedCheckout::with('items')->orderBy('abandoned_at', 'desc')->get()->map(fn ($c) => [
                'id' => $c->id, 'checkoutNumber' => $c->checkout_number,
                'customerName' => $c->customer_name, 'customerEmail' => $c->customer_email,
                'recoveryStatus' => $c->recovery_status, 'total' => (float) $c->total,
                'city' => $c->city, 'abandonedAt' => $c->abandoned_at?->toISOString(),
                'items' => $c->items->map(fn ($i) => ['title' => $i->title, 'quantity' => $i->quantity, 'price' => (float) $i->price]),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customerName' => ['required', 'string', 'max:190'],
            'customerEmail' => ['required', 'email', 'max:190'],
            'total' => ['required', 'numeric', 'min:0'],
            'city' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['nullable', 'string'],
            'items.*.title' => ['required', 'string', 'max:190'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
        ]);

        $checkout = $this->orders->recordAbandoned(\App\Support\TenantContext::store(), $data, $data['items']);

        return response()->json(['abandonedCheckout' => ['id' => $checkout->id, 'checkoutNumber' => $checkout->checkout_number]], 201);
    }

    public function show(string $storeSlug, string $abandonedCheckoutId): JsonResponse
    {
        $c = AbandonedCheckout::findOrFail($abandonedCheckoutId);

        return response()->json(['abandonedCheckout' => ['id' => $c->id, 'checkoutNumber' => $c->checkout_number, 'recoveryStatus' => $c->recovery_status, 'total' => (float) $c->total]]);
    }

    public function update(Request $request, string $storeSlug, string $abandonedCheckoutId): JsonResponse
    {
        $c = AbandonedCheckout::findOrFail($abandonedCheckoutId);
        $data = $request->validate([
            'recoveryStatus' => ['sometimes', 'in:not_sent,sent,recovered'],
        ]);
        if (isset($data['recoveryStatus'])) {
            $c->update(['recovery_status' => $data['recoveryStatus']]);
        }

        return response()->json(['ok' => true, 'recoveryStatus' => $c->refresh()->recovery_status]);
    }
}
