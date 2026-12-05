<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Models\Product;
use App\Services\ActionEngine;
use App\Services\AnalyticsService;
use App\Services\CartService;
use App\Services\OrderService;
use App\Support\TenantContext;
use GraphQL\GraphQL;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GraphQL endpoint built programmatically on webonyx/graphql-php.
 * Shares the exact same services as the REST API — one business core,
 * two protocols. Authentication & tenancy come from the same middleware.
 */
class GraphQLController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $store = TenantContext::store();

        $productType = new ObjectType([
            'name' => 'Product',
            'fields' => fn () => [
                'id' => Type::id(),
                'title' => Type::string(),
                'handle' => Type::string(),
                'price' => Type::float(),
                'status' => Type::string(),
                'vendor' => Type::string(),
                'totalAvailable' => Type::int(),
                'stockHealth' => Type::string(),
            ],
        ]);

        $discountType = new ObjectType([
            'name' => 'Discount',
            'fields' => fn () => [
                'id' => Type::id(),
                'code' => Type::string(),
                'type' => Type::string(),
                'value' => Type::float(),
                'active' => Type::boolean(),
                'usageCount' => Type::int(),
            ],
        ]);

        $orderItemType = new ObjectType([
            'name' => 'OrderItem',
            'fields' => fn () => [
                'title' => Type::string(),
                'sku' => Type::string(),
                'quantity' => Type::int(),
                'price' => Type::float(),
            ],
        ]);

        $orderType = new ObjectType([
            'name' => 'Order',
            'fields' => fn () => [
                'id' => Type::id(),
                'orderNumber' => Type::string(),
                'customerName' => Type::string(),
                'paymentStatus' => Type::string(),
                'fulfillmentStatus' => Type::string(),
                'total' => Type::float(),
                'items' => Type::listOf($orderItemType),
            ],
        ]);

        $storeType = new ObjectType([
            'name' => 'Store',
            'fields' => fn () => [
                'id' => Type::id(),
                'name' => Type::string(),
                'slug' => Type::string(),
                'currency' => Type::string(),
                'visibility' => Type::string(),
                'productCount' => Type::int(),
                'orderCount' => Type::int(),
            ],
        ]);

        $analyticsType = new ObjectType([
            'name' => 'AnalyticsSummary',
            'fields' => fn () => [
                'revenue' => Type::float(),
                'orders' => Type::int(),
                'averageOrderValue' => Type::float(),
                'profit' => Type::float(),
                'marginPercent' => Type::float(),
                'customerCount' => Type::int(),
            ],
        ]);

        $orderItemInput = new InputObjectType([
            'name' => 'OrderItemInput',
            'fields' => [
                'productId' => Type::nonNull(Type::id()),
                'quantity' => Type::nonNull(Type::int()),
            ],
        ]);

        $actionInput = new InputObjectType([
            'name' => 'ActionInput',
            'fields' => [
                'type' => Type::nonNull(Type::string()),
                'payload' => Type::string(), // JSON-encoded payload
            ],
        ]);

        $query = new ObjectType([
            'name' => 'Query',
            'fields' => fn () => [
                'store' => [
                    'type' => $storeType,
                    'resolve' => fn () => [
                        'id' => $store->id, 'name' => $store->name, 'slug' => $store->slug,
                        'currency' => $store->currency, 'visibility' => $store->storefront_visibility,
                        'productCount' => $store->products()->count(),
                        'orderCount' => $store->orders()->count(),
                    ],
                ],
                'products' => [
                    'type' => Type::listOf($productType),
                    'args' => ['status' => Type::string(), 'first' => Type::int()],
                    'resolve' => fn ($_root, $args) => Product::query()
                        ->when($args['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                        ->limit(min(100, $args['first'] ?? 25))
                        ->get()
                        ->map(fn (Product $p) => [
                            'id' => $p->id, 'title' => $p->title, 'handle' => $p->handle,
                            'price' => (float) $p->price, 'status' => $p->status, 'vendor' => $p->vendor,
                            'totalAvailable' => $p->totalAvailable(), 'stockHealth' => $p->stockHealth(),
                        ])->all(),
                ],
                'orders' => [
                    'type' => Type::listOf($orderType),
                    'args' => ['first' => Type::int()],
                    'resolve' => fn ($_root, $args) => $store->orders()->with('items')
                        ->orderBy('placed_at', 'desc')
                        ->limit(min(100, $args['first'] ?? 25))
                        ->get()
                        ->map(fn ($o) => [
                            'id' => $o->id,
                            'orderNumber' => $o->order_number,
                            'customerName' => $o->customer_name,
                            'paymentStatus' => $o->payment_status,
                            'fulfillmentStatus' => $o->fulfillment_status,
                            'total' => (float) $o->total,
                            'items' => $o->items->map(fn ($i) => [
                                'title' => $i->title, 'sku' => $i->sku,
                                'quantity' => $i->quantity, 'price' => (float) $i->price,
                            ])->all(),
                        ])->all(),
                ],
                'discounts' => [
                    'type' => Type::listOf($discountType),
                    'resolve' => fn () => Discount::all()->all(),
                ],
                'analytics' => [
                    'type' => $analyticsType,
                    'resolve' => fn () => app(AnalyticsService::class)->summary($store),
                ],
            ],
        ]);

        $mutation = new ObjectType([
            'name' => 'Mutation',
            'fields' => fn () => [
                'applyAction' => [
                    'type' => Type::string(), // JSON result summary
                    'args' => ['action' => Type::nonNull($actionInput)],
                    'resolve' => fn ($_root, $args) => json_encode(
                        app(ActionEngine::class)->apply($store, [
                            array_merge(['type' => $args['action']['type']],
                                json_decode($args['action']['payload'] ?? '{}', true) ?? []),
                        ])['results'][0] ?? []
                    ),
                ],
                'placeOrder' => [
                    'type' => $orderType,
                    'args' => [
                        'customerName' => Type::nonNull(Type::string()),
                        'customerEmail' => Type::nonNull(Type::string()),
                        'shippingCity' => Type::string(),
                        'discountCode' => Type::string(),
                        'shippingMethod' => Type::string(),
                        'items' => Type::nonNull(Type::listOf(Type::nonNull($orderItemInput))),
                    ],
                    'resolve' => function ($_root, $args) use ($store) {
                        $items = [];
                        foreach ($args['items'] as $line) {
                            $product = Product::with('levels')->findOrFail($line['productId']);
                            $items[] = [
                                'productId' => $product->id,
                                'title' => $product->title,
                                'sku' => $product->sku,
                                'quantity' => $line['quantity'],
                                'price' => (float) $product->price,
                                'chargeTax' => (bool) $product->charge_tax,
                            ];
                        }
                        $totals = app(CartService::class)->calculateForStore(
                            $store, array_map(fn ($i) => ['price' => $i['price'], 'qty' => $i['quantity'], 'chargeTax' => $i['chargeTax']], $items),
                            $args['discountCode'] ?? '', $args['shippingMethod'] ?? 'standard'
                        );
                        $order = app(OrderService::class)->place($store, [
                            'customerName' => $args['customerName'],
                            'customerEmail' => $args['customerEmail'],
                            'shippingCity' => $args['shippingCity'] ?? null,
                            'discountCode' => $args['discountCode'] ?? null,
                            'paymentMethod' => 'card',
                            'shippingMethod' => $args['shippingMethod'] ?? 'standard',
                            'discountAmount' => $totals['discountAmount'],
                            'taxAmount' => $totals['taxAmount'],
                            'total' => $totals['total'],
                        ], $items);

                        $order->load('items');

                        return [
                            'id' => $order->id,
                            'orderNumber' => $order->order_number,
                            'customerName' => $order->customer_name,
                            'paymentStatus' => $order->payment_status,
                            'fulfillmentStatus' => $order->fulfillment_status,
                            'total' => (float) $order->total,
                            'items' => $order->items->map(fn ($i) => [
                                'title' => $i->title, 'sku' => $i->sku,
                                'quantity' => $i->quantity, 'price' => (float) $i->price,
                            ])->all(),
                        ];
                    },
                ],
            ],
        ]);

        $schema = new Schema(['query' => $query, 'mutation' => $mutation]);

        $input = $request->validate([
            'query' => ['required', 'string', 'max:10000'],
            'variables' => ['sometimes', 'nullable', 'array'],
        ]);

        $result = GraphQL::executeQuery($schema, $input['query'], null, null, $input['variables'] ?? null);
        $output = $result->toArray();

        return response()->json($output, empty($output['errors']) ? 200 : 400);
    }
}
