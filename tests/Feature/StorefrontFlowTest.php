<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\RunsApi;
use Tests\TestCase;

/**
 * End-to-end HTTP flow: register → provision → catalog → price cart →
 * place order → inventory reflects the sale. This is the path an
 * integrated frontend would take.
 */
class StorefrontFlowTest extends TestCase
{
    use RefreshDatabase, RunsApi;

    public function test_full_storefront_flow(): void
    {
        $this->setUpApi();
        $store = $this->provisionStore('Flow Store', 'USD', 'studio_decor');
        $slug = $store['slug'];

        // 1. products exist from template provisioning
        $products = $this->authJson('GET', "/api/v1/stores/{$slug}/products", store: $slug)
            ->assertOk()->json('products');
        $this->assertNotEmpty($products);
        $first = $products[0];
        $stockBefore = $first['totalAvailable'];

        // 2. price the cart with a discount code
        $this->authJson('POST', "/api/v1/stores/{$slug}/discounts", [
            'code' => 'FLOW10', 'type' => 'percentage', 'value' => 10,
        ], $slug)->assertCreated();

        $totals = $this->authJson('POST', "/api/v1/stores/{$slug}/orders/calculate", [
            'items' => [['productId' => $first['id'], 'qty' => 2]],
            'discountCode' => 'FLOW10',
            'shippingMethod' => 'standard',
        ], $slug)->assertOk()->json('totals');
        $this->assertSame($first['price'] * 2, $totals['subtotal']);
        $this->assertSame(round($first['price'] * 2 * 0.10, 2), $totals['discountAmount']);
        $this->assertNull($totals['discountError']);

        // 3. bad code surfaces the storefront error copy
        $bad = $this->authJson('POST', "/api/v1/stores/{$slug}/discounts/validate", [
            'code' => 'MISSING', 'subtotal' => 100,
        ], $slug)->assertOk();
        $this->assertFalse($bad->json('valid'));
        $this->assertSame('Code "MISSING" not found.', $bad->json('discountError'));

        // 4. place the order (server re-prices; client totals are ignored)
        $order = $this->authJson('POST', "/api/v1/stores/{$slug}/orders", [
            'customerName' => 'Flow Customer',
            'customerEmail' => 'flow@example.com',
            'paymentMethod' => 'card',
            'shippingMethod' => 'standard',
            'discountCode' => 'FLOW10',
            'items' => [['productId' => $first['id'], 'title' => $first['title'], 'quantity' => 2, 'price' => $first['price']]],
        ], $slug)->assertCreated()->json('order');

        $this->assertSame('#1049', $order['orderNumber']);
        $this->assertSame('paid', $order['paymentStatus']);
        $this->assertSame($totals['total'], (float) $order['total']);

        // 5. inventory reflects the sale
        $after = $this->authJson('GET', "/api/v1/stores/{$slug}/products/{$first['id']}", store: $slug)
            ->assertOk()->json('product');
        $this->assertSame($stockBefore - 2, $after['totalAvailable']);
        $this->assertSame(2, $after['committed']);

        // 6. adjustments ledger has the Order entry
        $adjustments = $this->authJson('GET', "/api/v1/stores/{$slug}/inventory/adjustments", store: $slug)
            ->assertOk()->json('adjustments');
        $orderEntry = collect($adjustments)->first(fn ($a) => $a['reason'] === 'Order' && $a['delta'] === -2);
        $this->assertNotNull($orderEntry);

        // 7. discount usage counted
        $discounts = $this->authJson('GET', "/api/v1/stores/{$slug}/discounts", store: $slug)->json('discounts');
        $flow = collect($discounts)->firstWhere('code', 'FLOW10');
        $this->assertSame(1, $flow['usageCount']);

        // 8. analytics aggregates honestly
        $analytics = $this->authJson('GET', "/api/v1/stores/{$slug}/analytics/summary", store: $slug)
            ->assertOk()->json('analytics');
        $this->assertSame(1, $analytics['orders']);
        $this->assertSame($totals['total'], $analytics['revenue']);
    }

    public function test_variant_generation_cartesian_with_cap_and_sku_suffix(): void
    {
        $this->setUpApi();
        $store = $this->provisionStore('Variants Store', 'USD', 'studio_decor');
        $slug = $store['slug'];

        $product = $this->authJson('POST', "/api/v1/stores/{$slug}/products", [
            'title' => 'Variant Tee', 'price' => 20, 'stock' => 6,
        ], $slug)->assertCreated()->json('product');

        $res = $this->authJson('POST', "/api/v1/stores/{$slug}/products/{$product['id']}/variants/generate", [
            'options' => [
                ['name' => 'Color', 'values' => ['Black', 'White']],
                ['name' => 'Size', 'values' => ['S', 'M', 'L']],
            ],
        ], $slug)->assertOk()->json('variants');

        $this->assertCount(6, $res); // 2×3 combos
        $first = $res[0];
        $this->assertMatchesRegularExpression('/^[A-Z0-9]+$/', substr($first['sku'], strrpos($first['sku'], '-') + 1));
        $this->assertSame(1, $first['available']); // floor(6 stock / 6 combos)
    }
}
