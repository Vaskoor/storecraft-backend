<?php

namespace Tests\Feature;

use App\Models\InventoryLevel;
use App\Models\Location;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Inventory semantics parity with storeLogic.ts: floor-at-zero adjust,
 * move-only-available transfer, PO receive remaining, stock health.
 */
class InventoryOpsTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = Store::forceCreate([
            'user_id' => User::factory()->create()->id,
            'name' => 'Inv Store', 'slug' => 'inv-'.uniqid(), 'currency' => 'USD',
        ]);
        \App\Support\TenantContext::set($this->store);
    }

    protected function tearDown(): void
    {
        \App\Support\TenantContext::flush();
        parent::tearDown();
    }

    private function product(int $stockAt, string $locId): Product
    {
        $p = Product::create(['title' => 'Inv P'.uniqid(), 'handle' => 'inv-'.uniqid(), 'price' => 10, 'sku' => 'S-'.uniqid()]);
        InventoryLevel::create(['product_id' => $p->id, 'location_id' => $locId, 'available' => $stockAt]);

        return $p;
    }

    public function test_adjust_floors_at_zero(): void
    {
        $loc = Location::create(['name' => 'A', 'city' => 'Austin', 'is_default' => true]);
        $p = $this->product(3, $loc->id);

        $new = InventoryService::adjust($p, $loc->id, -10, 'Correction');
        $this->assertSame(0, $new);
        $this->assertSame(0, (int) $p->refresh()->totalAvailable());

        $new = InventoryService::adjust($p, $loc->id, 25, 'Restock');
        $this->assertSame(25, $new);
        $this->assertSame(2, $p->adjustments()->count());
    }

    public function test_transfer_moves_only_available(): void
    {
        $from = Location::create(['name' => 'From', 'city' => 'Austin']);
        $to = Location::create(['name' => 'To', 'city' => 'Kathmandu']);
        $p = $this->product(5, $from->id);

        $moved = InventoryService::transfer($p, $from->id, $to->id, 8);
        $this->assertSame(5, $moved);
        $this->assertSame(0, (int) $p->refresh()->levels()->where('location_id', $from->id)->first()->available);
        $this->assertSame(5, (int) $p->levels()->where('location_id', $to->id)->first()->available);

        // same-location and non-positive guards
        $this->assertSame(0, InventoryService::transfer($p, $to->id, $to->id, 3));
        $this->assertSame(0, InventoryService::transfer($p, $from->id, $to->id, -2));
    }

    public function test_receive_purchase_order_delivers_remaining(): void
    {
        $loc = Location::create(['name' => 'Dest', 'city' => 'Austin', 'is_default' => true]);
        $p = $this->product(2, $loc->id);
        $p->update(['incoming' => 10]);

        $po = PurchaseOrder::create([
            'po_number' => 'PO-TEST1', 'supplier' => 'Test Supplier',
            'destination_location_id' => $loc->id, 'status' => 'ordered',
        ]);
        $po->items()->create([
            'product_id' => $p->id, 'title' => $p->title, 'sku' => $p->sku,
            'ordered_qty' => 10, 'received_qty' => 3, 'cost_per_unit' => 5,
        ]);

        $po = InventoryService::receivePurchaseOrder($po);
        $this->assertSame('received', $po->status);
        // frontend semantics: remaining qty is delivered, then receivedQty is set to orderedQty
        $this->assertSame(10, (int) $po->items->first()->received_qty);
        $this->assertSame(9, (int) $p->refresh()->totalAvailable()); // 2 + 7 (the remaining)
        $this->assertSame(3, (int) $p->incoming); // 10 - 7

        // idempotent
        $po = InventoryService::receivePurchaseOrder($po);
        $this->assertSame('received', $po->status);
        $this->assertSame(9, (int) $p->refresh()->totalAvailable());
    }

    public function test_complete_stock_transfer_moves_all_items(): void
    {
        $from = Location::create(['name' => 'Origin', 'city' => 'Austin']);
        $to = Location::create(['name' => 'Dest2', 'city' => 'Pokhara']);
        $p1 = $this->product(10, $from->id);
        $p2 = $this->product(4, $from->id);

        $t = StockTransfer::create([
            'transfer_number' => 'TR-TEST1',
            'origin_location_id' => $from->id, 'destination_location_id' => $to->id,
            'status' => 'pending',
        ]);
        foreach ([$p1, $p2] as $p) {
            $t->items()->create(['product_id' => $p->id, 'title' => $p->title, 'sku' => $p->sku, 'quantity' => 2]);
        }

        $t = InventoryService::completeStockTransfer($t);
        $this->assertSame('received', $t->status);
        $this->assertSame(2, (int) $p1->refresh()->levels()->where('location_id', $to->id)->first()->available);
        $this->assertSame(2, (int) $p2->refresh()->levels()->where('location_id', $to->id)->first()->available);
    }

    public function test_stock_health_thresholds(): void
    {
        $this->assertSame('out_of_stock', InventoryService::stockHealth(0));
        $this->assertSame('low_stock', InventoryService::stockHealth(8));
        $this->assertSame('low_stock', InventoryService::stockHealth(1));
        $this->assertSame('in_stock', InventoryService::stockHealth(9));
        $this->assertSame('in_stock', InventoryService::stockHealth(1000));
    }
}
