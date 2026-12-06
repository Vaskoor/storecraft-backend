<?php

namespace App\Services;

use App\Models\InventoryAdjustment;
use App\Models\InventoryLevel;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockTransfer;
use Illuminate\Support\Facades\DB;

/**
 * Inventory operations — mirrors the semantics of storeLogic.ts:
 * adjust (floor at 0), transfer (move what is available, never more),
 * purchase-order receive (deliver remaining qty, decrease incoming),
 * stock-transfer receive (move every item, mark received).
 */
class InventoryService
{
    public static function stockHealth(int $available): string
    {
        if ($available <= 0) {
            return 'out_of_stock';
        }
        if ($available <= 8) {
            return 'low_stock';
        }

        return 'in_stock';
    }

    /** Adjust a product's available count at one location. Ledger entry + return new count. */
    public static function adjust(Product $product, string $locationId, int $delta, string $reason = 'Correction'): int
    {
        return DB::transaction(function () use ($product, $locationId, $delta, $reason) {
            $level = InventoryLevel::firstOrCreate(
                ['product_id' => $product->id, 'location_id' => $locationId],
                ['available' => 0]
            );
            $newAvailable = max(0, (int) $level->available + $delta);
            $level->update(['available' => $newAvailable]);

            InventoryAdjustment::create([
                'product_id' => $product->id,
                'location_id' => $locationId,
                'delta' => $delta,
                'new_available' => $newAvailable,
                'reason' => in_array($reason, InventoryAdjustment::REASONS, true) ? $reason : 'Correction',
            ]);

            return $newAvailable;
        });
    }

    /** Move stock between locations. Moves only what is available at the source. */
    public static function transfer(Product $product, string $fromLocationId, string $toLocationId, int $quantity): int
    {
        if ($fromLocationId === $toLocationId || $quantity <= 0) {
            return 0;
        }

        return DB::transaction(function () use ($product, $fromLocationId, $toLocationId, $quantity) {
            $source = InventoryLevel::firstOrCreate(
                ['product_id' => $product->id, 'location_id' => $fromLocationId],
                ['available' => 0]
            );
            $actualMove = min(max(0, (int) $source->available), $quantity);
            if ($actualMove <= 0) {
                return 0;
            }
            $source->decrement('available', $actualMove);

            $dest = InventoryLevel::firstOrCreate(
                ['product_id' => $product->id, 'location_id' => $toLocationId],
                ['available' => 0]
            );
            $dest->increment('available', $actualMove);

            return $actualMove;
        });
    }

    /** Receive the remaining quantity of a purchase order into its destination location. */
    public static function receivePurchaseOrder(PurchaseOrder $po): PurchaseOrder
    {
        if ($po->status === 'received') {
            return $po;
        }

        return DB::transaction(function () use ($po) {
            foreach ($po->items as $item) {
                $remaining = max(0, $item->ordered_qty - $item->received_qty);
                if ($remaining > 0 && $item->product_id) {
                    $product = Product::find($item->product_id);
                    if ($product) {
                        $level = InventoryLevel::firstOrCreate(
                            ['product_id' => $product->id, 'location_id' => $po->destination_location_id],
                            ['available' => 0]
                        );
                        $level->increment('available', $remaining);
                        if ($product->incoming > 0) {
                            $product->update(['incoming' => max(0, $product->incoming - $remaining)]);
                        }
                    }
                    $item->update(['received_qty' => $item->ordered_qty]);
                }
            }
            $po->update(['status' => 'received']);

            return $po->refresh();
        });
    }

    /** Complete a stock transfer: move every item, then mark received. */
    public static function completeStockTransfer(StockTransfer $transfer): StockTransfer
    {
        if ($transfer->status === 'received') {
            return $transfer;
        }

        return DB::transaction(function () use ($transfer) {
            foreach ($transfer->items as $item) {
                if ($item->product_id) {
                    $product = Product::find($item->product_id);
                    if ($product) {
                        self::transfer($product, $transfer->origin_location_id, $transfer->destination_location_id, $item->quantity);
                    }
                }
            }
            $transfer->update(['status' => 'received']);

            return $transfer->refresh();
        });
    }
}
