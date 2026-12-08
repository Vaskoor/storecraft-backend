<?php

namespace Tests\Feature;

use App\Models\Discount;
use App\Models\Store;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pricing engine parity with the frontend calculateCartTotals():
 * shipping rates, free-shipping threshold, discount validation errors,
 * tax ratio on chargeable lines, fixed-discount cap.
 */
class CartMathTest extends TestCase
{
    use RefreshDatabase;

    private CartService $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cart = new CartService;
    }

    private function discounts(array $defs): array
    {
        return collect($defs)->map(fn ($d) => new Discount(['code' => $d['code'], 'type' => $d['type'], 'value' => $d['value'], 'min_subtotal' => $d['minSubtotal'] ?? 0, 'active' => $d['active'] ?? true]))->all();
    }

    public function test_usd_totals_with_percentage_discount_and_free_shipping(): void
    {
        $result = $this->cart->calculate(
            [['price' => 100, 'qty' => 2, 'chargeTax' => true], ['price' => 50, 'qty' => 1, 'chargeTax' => true]],
            $this->discounts([['code' => 'TEN', 'type' => 'percentage', 'value' => 10]]),
            'ten', 'standard', 8.25, 150, 'USD'
        );

        $this->assertSame(250.0, $result['subtotal']);
        $this->assertSame(25.0, $result['discountAmount']);
        // subtotal 250 ≥ 150 → free standard shipping
        $this->assertSame(0.0, $result['shippingCost']);
        // tax: 8.25% of (250-25) = 18.5625 → 18.56
        $this->assertSame(18.56, $result['taxAmount']);
        $this->assertSame(243.56, $result['total']);
    }

    public function test_under_threshold_shipping_and_express_rate(): void
    {
        $r1 = $this->cart->calculate([['price' => 40, 'qty' => 1]], [], '', 'standard', 0, 150, 'USD');
        $this->assertSame(12.0, $r1['shippingCost']);

        $r2 = $this->cart->calculate([['price' => 40, 'qty' => 1]], [], '', 'express', 0, 150, 'USD');
        $this->assertSame(24.0, $r2['shippingCost']);

        // NPR rates
        $r3 = $this->cart->calculate([['price' => 1200, 'qty' => 1]], [], '', 'standard', 0, 5000, 'NPR');
        $this->assertSame(150.0, $r3['shippingCost']);

        $r4 = $this->cart->calculate([['price' => 1200, 'qty' => 1]], [], '', 'express', 0, 5000, 'NPR');
        $this->assertSame(350.0, $r4['shippingCost']);
    }

    public function test_free_shipping_discount_forces_zero_shipping(): void
    {
        $r = $this->cart->calculate(
            [['price' => 60, 'qty' => 1]],
            $this->discounts([['code' => 'SHIPFREE', 'type' => 'free_shipping', 'value' => 0]]),
            'shipfree', 'standard', 0, 150, 'USD'
        );
        $this->assertSame(0.0, $r['shippingCost']);
    }

    public function test_fixed_discount_capped_at_subtotal(): void
    {
        $r = $this->cart->calculate(
            [['price' => 20, 'qty' => 1]],
            $this->discounts([['code' => 'BIG', 'type' => 'fixed', 'value' => 500]]),
            'big', 'standard', 0, 150, 'USD'
        );
        $this->assertSame(20.0, $r['discountAmount']);
        // parity with frontend: shipping is computed on the PRE-discount subtotal (20 < 150 → $12)
        $this->assertSame(12.0, $r['total']);
    }

    public function test_tax_only_applies_to_chargeable_ratio(): void
    {
        // 200 chargeable + 100 non-taxable = 300 subtotal, 1/3 exempt
        // threshold 150 → subtotal 300 qualifies for free standard shipping
        $r = $this->cart->calculate(
            [['price' => 100, 'qty' => 2, 'chargeTax' => true], ['price' => 100, 'qty' => 1, 'chargeTax' => false]],
            [], '', 'standard', 10, 150, 'USD'
        );
        // discounted subtotal 300, ratio 200/300 → taxable base 200 → tax 20.00
        $this->assertSame(300.0, $r['subtotal']);
        $this->assertSame(20.0, $r['taxAmount']);
        $this->assertSame(320.0, $r['total']);
    }

    public function test_discount_error_messages_match_storefront_copy(): void
    {
        $items = [['price' => 30, 'qty' => 1, 'chargeTax' => true]];

        $unknown = $this->cart->calculate($items, $this->discounts([]), 'NOPE', 'standard', 0, 150, 'USD');
        $this->assertSame('Code "NOPE" not found.', $unknown['discountError']);

        $inactive = $this->cart->calculate(
            $items,
            $this->discounts([['code' => 'OLD', 'type' => 'percentage', 'value' => 5, 'active' => false]]),
            'old', 'standard', 0, 150, 'USD'
        );
        $this->assertSame('Code "OLD" is currently inactive.', $inactive['discountError']);

        $min = $this->cart->calculate(
            $items,
            $this->discounts([['code' => 'MIN50', 'type' => 'percentage', 'value' => 5, 'minSubtotal' => 50]]),
            'min50', 'standard', 0, 150, 'USD'
        );
        $this->assertSame('Minimum subtotal of $50 required for MIN50.', $min['discountError']);
    }

    public function test_calculate_for_store_uses_store_currency_and_tax_settings(): void
    {
        $store = Store::forceCreate([
            'user_id' => \App\Models\User::factory()->create()->id,
            'name' => 'Math Store', 'slug' => 'math-store-'.uniqid(),
            'currency' => 'NPR', 'free_shipping_threshold' => 5000,
            'checkout_settings' => ['taxRatePercent' => 13],
        ]);

        $r = $this->cart->calculateForStore($store, [['price' => 6000, 'qty' => 1, 'chargeTax' => true]], '', 'standard');
        $this->assertSame(0.0, $r['shippingCost']); // 6000 ≥ 5000
        $this->assertSame(780.0, $r['taxAmount']); // 13% of 6000
    }
}
