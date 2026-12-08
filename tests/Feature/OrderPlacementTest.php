<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Discount;
use App\Models\InventoryAdjustment;
use App\Models\InventoryLevel;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Order placement parity with placeStorefrontOrder(): numbering, payment
 * status, inventory decrement + committed, ledger, discount usage,
 * customer upsert — and draft conversion.
 */
class OrderPlacementTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $orders;
    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->orders = new OrderService;
        $store = Store::forceCreate([
            'user_id' => User::factory()->create()->id,
            'name' => 'Order Store', 'slug' => 'order-store-'.uniqid(),
            'currency' => 'USD', 'free_shipping_threshold' => 150,
        ]);
        \App\Support\TenantContext::set($store);
        $this->store = $store;
    }

    protected function tearDown(): void
    {
        \App\Support\TenantContext::flush();
        parent::tearDown();
    }

    private function makeProduct(float $price, int $stock): Product
    {
        $loc = \App\Models\Location::create(['name' => 'Main', 'city' => 'Austin', 'is_default' => true]);
        $product = Product::create(['title' => 'P-'.$price, 'handle' => 'p-'.uniqid(), 'price' => $price, 'sku' => 'SKU-'.uniqid()]);
        InventoryLevel::create(['product_id' => $product->id, 'location_id' => $loc->id, 'available' => $stock]);

        return $product->refresh();
    }

    public function test_place_order_updates_everything(): void
    {
        $product = $this->makeProduct(100, 5);
        $discount = Discount::create(['code' => 'TEN', 'type' => 'percentage', 'value' => 10]);

        $order = $this->orders->place($this->store, [
            'customerName' => 'Jane Buyer',
            'customerEmail' => 'jane@example.com',
            'paymentMethod' => 'card',
            'shippingMethod' => 'standard',
            'discountCode' => 'TEN',
            'discountAmount' => 10,
            'taxAmount' => 7.43,
            'total' => 97.43,
        ], [
            ['productId' => $product->id, 'title' => $product->title, 'sku' => $product->sku, 'quantity' => 1, 'price' => 100],
        ]);

        $this->assertSame('#1049', $order->order_number);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('unfulfilled', $order->fulfillment_status);
        $this->assertSame('Standard Studio Ground', $order->shipping_method);
        $this->assertSame('Austin, TX', $order->shipping_city);

        // inventory: 5-1=4, committed 0→1, one ledger entry
        $this->assertSame(4, (int) $product->refresh()->totalAvailable());
        $this->assertSame(1, (int) $product->committed);
        $adj = InventoryAdjustment::where('product_id', $product->id)->first();
        $this->assertNotNull($adj);
        $this->assertSame(-1, $adj->delta);
        $this->assertSame(4, $adj->new_available);
        $this->assertSame('Order', $adj->reason);

        // discount usage incremented
        $this->assertSame(1, (int) $discount->refresh()->usage_count);

        // customer upserted with stats
        $customer = Customer::where('email', 'jane@example.com')->first();
        $this->assertNotNull($customer);
        $this->assertSame(1, $customer->orders_count);
        $this->assertEqualsWithDelta(97.43, (float) $customer->total_spent, 0.001);
    }

    public function test_cod_order_is_pending_and_second_order_appends_customer(): void
    {
        $product = $this->makeProduct(50, 10);

        $first = $this->orders->place($this->store, [
            'customerName' => 'Bob Cod', 'customerEmail' => 'bob@example.com',
            'paymentMethod' => 'cod', 'shippingMethod' => 'standard', 'total' => 50,
        ], [['productId' => $product->id, 'title' => $product->title, 'quantity' => 1, 'price' => 50]]);
        $this->assertSame('pending', $first->payment_status);
        $this->assertSame('#1049', $first->order_number);

        $second = $this->orders->place($this->store, [
            'customerName' => 'Bob Cod', 'customerEmail' => 'BOB@example.com',
            'paymentMethod' => 'card', 'shippingMethod' => 'standard', 'total' => 100,
        ], [['productId' => $product->id, 'title' => $product->title, 'quantity' => 2, 'price' => 50]]);

        $this->assertSame('#1050', $second->order_number);
        $customer = Customer::whereRaw('LOWER(email) = ?', ['bob@example.com'])->first();
        $this->assertSame(2, $customer->orders_count);
        $this->assertEqualsWithDelta(150.0, (float) $customer->total_spent, 0.001);
    }

    public function test_npr_store_shipping_label_and_default_city(): void
    {
        $nprStore = Store::forceCreate([
            'user_id' => $this->store->user_id,
            'name' => 'NPR Store', 'slug' => 'npr-store-'.uniqid(),
            'currency' => 'NPR', 'free_shipping_threshold' => 5000,
        ]);
        \App\Support\TenantContext::set($nprStore);
        $product = $this->makeProduct(2500, 10);

        $order = $this->orders->place($nprStore, [
            'customerName' => 'Nima Sherpa', 'customerEmail' => 'nima@example.com',
            'paymentMethod' => 'esewa', 'shippingMethod' => 'express', 'total' => 2500,
        ], [['productId' => $product->id, 'title' => $product->title, 'quantity' => 1, 'price' => 2500]]);

        $this->assertSame('Same-Day / Priority Valley Courier', $order->shipping_method);
        $this->assertSame('Kathmandu, NP', $order->shipping_city);
        $this->assertSame('Nepal', Customer::whereRaw('LOWER(email) = ?', ['nima@example.com'])->first()?->country);
    }

    public function test_draft_conversion_completes_draft(): void
    {
        $product = $this->makeProduct(80, 6);
        $draft = \App\Models\DraftOrder::create([
            'draft_number' => '#D1', 'customer_name' => 'Drafty', 'customer_email' => 'drafty@example.com',
            'shipping_city' => 'Austin, TX', 'status' => 'open', 'total' => 160,
        ]);
        $draft->items()->create(['product_id' => $product->id, 'title' => $product->title, 'sku' => $product->sku, 'quantity' => 2, 'price' => 80]);

        $order = $this->orders->convertDraft($this->store, $draft);
        $this->assertNotNull($order);
        $this->assertSame('#1049', $order->order_number);
        $this->assertSame('completed', $draft->refresh()->status);
        $this->assertSame(4, (int) $product->refresh()->totalAvailable());

        // second conversion attempt returns null
        $this->assertNull($this->orders->convertDraft($this->store, $draft));
    }
}
