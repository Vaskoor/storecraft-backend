<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DraftOrder;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DraftOrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'draftOrders' => DraftOrder::with('items')->orderBy('created_at', 'desc')->get()->map(fn ($d) => [
                'id' => $d->id, 'draftNumber' => $d->draft_number, 'customerName' => $d->customer_name,
                'customerEmail' => $d->customer_email, 'shippingCity' => $d->shipping_city,
                'status' => $d->status, 'total' => (float) $d->total, 'note' => $d->note,
                'items' => $d->items->map(fn ($i) => [
                    'productId' => $i->product_id, 'title' => $i->title, 'sku' => $i->sku,
                    'quantity' => $i->quantity, 'price' => (float) $i->price,
                ]),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customerName' => ['required', 'string', 'max:190'],
            'customerEmail' => ['required', 'email', 'max:190'],
            'shippingCity' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['nullable', 'string'],
            'items.*.title' => ['required', 'string', 'max:190'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
        ]);

        $draft = DraftOrder::create([
            'draft_number' => '#D'.strtoupper(Str::random(5)),
            'customer_name' => $data['customerName'],
            'customer_email' => $data['customerEmail'],
            'shipping_city' => $data['shippingCity'] ?? null,
            'note' => $data['note'] ?? null,
            'status' => 'open',
            'total' => round(array_sum(array_map(fn ($i) => (float) $i['price'] * (int) $i['quantity'], $data['items'])), 2),
        ]);
        foreach ($data['items'] as $item) {
            $draft->items()->create(collect($item)->mapWithKeys(fn ($v, $k) => [
                ['productId' => 'product_id', 'quantity' => 'quantity', 'title' => 'title', 'sku' => 'sku', 'price' => 'price'][$k] => $v,
            ])->all());
        }

        return response()->json(['draftOrder' => ['id' => $draft->id, 'draftNumber' => $draft->draft_number, 'status' => $draft->status, 'total' => (float) $draft->total]], 201);
    }

    public function show(string $storeSlug, string $draftOrderId): JsonResponse
    {
        $d = DraftOrder::with('items')->findOrFail($draftOrderId);

        return response()->json(['draftOrder' => ['id' => $d->id, 'draftNumber' => $d->draft_number, 'status' => $d->status, 'total' => (float) $d->total]]);
    }

    /** Convert an open draft into a real order (stock, customer, ledger all updated). */
    public function convert(string $storeSlug, string $draftOrderId): JsonResponse
    {
        $draft = DraftOrder::with('items')->findOrFail($draftOrderId);
        $order = $this->orders->convertDraft(\App\Support\TenantContext::store(), $draft);

        if ($order === null) {
            return response()->json(['error' => 'Draft is already completed.'], 409);
        }

        return response()->json([
            'ok' => true,
            'order' => StoreController::orderArray($order),
            'draftStatus' => $draft->refresh()->status,
        ], 201);
    }
}
