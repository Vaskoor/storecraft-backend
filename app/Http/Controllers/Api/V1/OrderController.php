<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\CartService;
use App\Services\OrderService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(private CartService $cart, private OrderService $orders) {}

    public function index(Request $request): JsonResponse
    {
        $orders = Order::with('items')
            ->when($request->query('paymentStatus'), fn ($q, $v) => $q->where('payment_status', $v))
            ->when($request->query('fulfillmentStatus'), fn ($q, $v) => $q->where('fulfillment_status', $v))
            ->when($request->query('search'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('order_number', 'LIKE', "%{$v}%")
                ->orWhere('customer_name', 'LIKE', "%{$v}%")
                ->orWhere('customer_email', 'LIKE', "%{$v}%")))
            ->orderBy('placed_at', 'desc')
            ->get();

        return response()->json([
            'orders' => $orders->map(fn ($o) => StoreController::orderArray($o)),
        ]);
    }

    /** Price a cart exactly like the storefront does (preview, no side effects). */
    public function calculate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['nullable', 'string'],
            'items.*.price' => ['required_without:items.*.productId', 'numeric', 'min:0'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.chargeTax' => ['sometimes', 'boolean'],
            'discountCode' => ['nullable', 'string', 'max:60'],
            'shippingMethod' => ['sometimes', Rule::in(['standard', 'express'])],
        ]);

        $store = TenantContext::store();
        $items = [];
        foreach ($data['items'] as $i => $line) {
            $price = $line['price'] ?? null;
            $chargeTax = $line['chargeTax'] ?? true;
            if (! empty($line['productId'])) {
                $product = \App\Models\Product::with('levels')->find($line['productId']);
                if (! $product) {
                    return response()->json(['error' => "Product {$line['productId']} not found."], 404);
                }
                $price = $price ?? (float) $product->price;
                $chargeTax = $line['chargeTax'] ?? (bool) $product->charge_tax;
            }
            $items[] = ['price' => $price, 'qty' => $line['qty'], 'chargeTax' => $chargeTax];
        }

        $totals = $this->cart->calculateForStore(
            $store, $items,
            $data['discountCode'] ?? '',
            $data['shippingMethod'] ?? 'standard'
        );

        return response()->json(['totals' => $totals]);
    }

    /** Place an order: cart must already be priced via /orders/calculate or inline totals. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customerName' => ['required', 'string', 'max:190'],
            'customerEmail' => ['required', 'email', 'max:190'],
            'shippingAddress' => ['nullable', 'string', 'max:500'],
            'shippingCity' => ['nullable', 'string', 'max:120'],
            'paymentMethod' => ['required', Rule::in(Order::PAYMENT_METHODS)],
            'paymentReference' => ['nullable', 'string', 'max:190'],
            'shippingMethod' => ['sometimes', Rule::in(['standard', 'express'])],
            'discountCode' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:2000'],
            'customerSignedIn' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['nullable', 'string'],
            'items.*.variantId' => ['nullable', 'string'],
            'items.*.title' => ['required', 'string', 'max:190'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
        ]);

        $store = TenantContext::store();

        // server-side re-pricing: never trust client totals
        $cartItems = array_map(fn ($l) => [
            'price' => (float) $l['price'], 'qty' => (int) $l['quantity'],
            'chargeTax' => ! isset($l['productId']) || (bool) (\App\Models\Product::find($l['productId'])?->charge_tax ?? true),
        ], $data['items']);
        $totals = $this->cart->calculateForStore($store, $cartItems, $data['discountCode'] ?? '', $data['shippingMethod'] ?? 'standard');

        $order = $this->orders->place($store, [
            ...collect($data)->only([
                'customerName', 'customerEmail', 'shippingAddress', 'shippingCity',
                'paymentMethod', 'paymentReference', 'shippingMethod', 'discountCode', 'note', 'customerSignedIn',
            ])->all(),
            'discountAmount' => $totals['discountAmount'],
            'taxAmount' => $totals['taxAmount'],
            'total' => $totals['total'],
        ], $data['items']);

        return response()->json([
            'order' => StoreController::orderArray($order),
            'totals' => $totals,
        ], 201);
    }

    public function show(string $storeSlug, string $orderId): JsonResponse
    {
        $order = Order::with('items')->findOrFail($orderId);

        return response()->json(['order' => StoreController::orderArray($order)]);
    }

    public function update(Request $request, string $storeSlug, string $orderId): JsonResponse
    {
        $order = Order::findOrFail($orderId);
        $data = $request->validate([
            'paymentStatus' => ['sometimes', Rule::in(Order::PAYMENT_STATUSES)],
            'fulfillmentStatus' => ['sometimes', Rule::in(Order::FULFILLMENT_STATUSES)],
            'trackingNumber' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);
        $order->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['paymentStatus' => 'payment_status', 'fulfillmentStatus' => 'fulfillment_status', 'trackingNumber' => 'tracking_number'][$k] => $v,
        ])->all());

        return response()->json(['order' => StoreController::orderArray($order->refresh())]);
    }
}
