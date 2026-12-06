<?php

namespace App\Services;

use App\Models\AbandonedCheckout;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\DraftOrder;
use App\Models\InventoryLevel;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * Order placement — port of placeStorefrontOrder():
 *  - order number = max numeric part of existing numbers + 1 (base 1048)
 *  - COD → payment pending, anything else → paid; fulfillment unfulfilled
 *  - shipping method label depends on currency
 *  - stock decremented at the default location (floor 0), committed += qty,
 *    variant stock decremented per line, ledger adjustment per product
 *  - discount usage_count++
 *  - customer upserted by lowercase email (ordersCount/totalSpent/hasAccount)
 */
class OrderService
{
    public function place(Store $store, array $payload, array $items): Order
    {
        return DB::transaction(function () use ($store, $payload, $items) {
            $maxNum = 1048;
            foreach ($store->orders()->get(['order_number']) as $o) {
                if (preg_match('/(\d+)/', $o->order_number, $m)) {
                    $maxNum = max($maxNum, (int) $m[1]);
                }
            }
            $orderNumber = '#'.($maxNum + 1);

            $defaultLoc = $store->locations()->orderByDesc('is_default')->first()
                ?? $store->locations()->first();
            $defaultLocId = $defaultLoc?->id;

            $order = Order::create([
                'order_number' => $orderNumber,
                'customer_name' => trim($payload['customerName'] ?? '') ?: 'Guest Shopper',
                'customer_email' => trim($payload['customerEmail'] ?? '') ?: 'guest@example.com',
                'payment_status' => ($payload['paymentMethod'] ?? '') === 'cod' ? 'pending' : 'paid',
                'payment_method' => $payload['paymentMethod'] ?? null,
                'payment_reference' => $payload['paymentReference'] ?? null,
                'payment_provider_detail' => $payload['paymentProviderDetail'] ?? null,
                'fulfillment_status' => 'unfulfilled',
                'shipping_method' => ($payload['shippingMethod'] ?? 'standard') === 'express'
                    ? ($store->currency === 'NPR' ? 'Same-Day / Priority Valley Courier' : 'Express 2-Day Courier')
                    : ($store->currency === 'NPR' ? 'Standard Nepal Courier' : 'Standard Studio Ground'),
                'discount_code' => $payload['discountCode'] ?? null,
                'discount_amount' => $payload['discountAmount'] ?? 0,
                'tax_amount' => $payload['taxAmount'] ?? 0,
                'note' => trim($payload['note'] ?? '') ?: null,
                'customer_signed_in' => (bool) ($payload['customerSignedIn'] ?? false),
                'total' => $payload['total'] ?? 0,
                'shipping_city' => trim($payload['shippingCity'] ?? '')
                    ?: ($store->currency === 'NPR' ? 'Kathmandu, NP' : 'Austin, TX'),
                'shipping_address' => trim($payload['shippingAddress'] ?? '') ?: null,
                'placed_at' => now(),
            ]);

            $byProduct = [];
            foreach ($items as $line) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['productId'] ?? null,
                    'variant_id' => $line['variantId'] ?? null,
                    'variant_title' => $line['variantTitle'] ?? null,
                    'title' => $line['title'],
                    'sku' => $line['sku'] ?? null,
                    'quantity' => (int) $line['quantity'],
                    'price' => $line['price'],
                    'charge_tax' => $line['chargeTax'] ?? true,
                ]);
                if (! empty($line['productId'])) {
                    $byProduct[$line['productId']][] = $line;
                }
            }

            foreach ($byProduct as $productId => $lines) {
                $product = Product::find($productId);
                if (! $product || ! $defaultLocId) {
                    continue;
                }
                $qty = array_sum(array_map(fn ($l) => (int) $l['quantity'], $lines));
                $level = InventoryLevel::firstOrCreate(
                    ['product_id' => $product->id, 'location_id' => $defaultLocId],
                    ['available' => 0]
                );
                $nextAvail = max(0, (int) $level->available - $qty);
                $level->update(['available' => $nextAvail]);

                foreach ($lines as $line) {
                    if (! empty($line['variantId'])) {
                        $variant = ProductVariant::find($line['variantId']);
                        if ($variant) {
                            $variant->update(['available' => max(0, (int) $variant->available - (int) $line['quantity'])]);
                        }
                    }
                }

                $product->increment('committed', $qty);

                \App\Models\InventoryAdjustment::create([
                    'product_id' => $product->id,
                    'location_id' => $defaultLocId,
                    'delta' => -$qty,
                    'new_available' => $nextAvail,
                    'reason' => 'Order',
                ]);
            }

            $discountCode = $payload['discountCode'] ?? null;
            if ($discountCode) {
                Discount::where('code', 'LIKE', $discountCode)
                    ->orWhereRaw('UPPER(code) = ?', [strtoupper($discountCode)])
                    ->increment('usage_count');
            }

            $email = strtolower($order->customer_email);
            $customer = Customer::whereRaw('LOWER(email) = ?', [$email])->first();
            if ($customer) {
                $customer->update([
                    'orders_count' => $customer->orders_count + 1,
                    'total_spent' => round((float) $customer->total_spent + (float) $order->total, 2),
                    'has_account' => $customer->has_account || (bool) ($payload['customerSignedIn'] ?? false),
                ]);
            } else {
                Customer::create([
                    'name' => $order->customer_name,
                    'email' => $order->customer_email,
                    'city' => $order->shipping_city,
                    'country' => $store->currency === 'NPR' ? 'Nepal' : 'United States',
                    'orders_count' => 1,
                    'total_spent' => $order->total,
                    'accepts_marketing' => (bool) ($payload['customerSignedIn'] ?? false),
                    'has_account' => (bool) ($payload['customerSignedIn'] ?? false),
                ]);
            }

            return $order->refresh()->load('items');
        });
    }

    /** Convert an open draft order to a real order (mirrors convertDraftOrderToOrder). */
    public function convertDraft(Store $store, DraftOrder $draft): ?Order
    {
        if ($draft->status === 'completed') {
            return null;
        }

        $items = $draft->items->map(fn ($i) => [
            'productId' => $i->product_id,
            'variantId' => $i->variant_id,
            'variantTitle' => $i->variant_title,
            'title' => $i->title,
            'sku' => $i->sku,
            'quantity' => $i->quantity,
            'price' => (float) $i->price,
            'chargeTax' => (bool) $i->charge_tax,
        ])->all();

        $order = $this->place($store, [
            'customerName' => $draft->customer_name,
            'customerEmail' => $draft->customer_email,
            'shippingAddress' => 'Invoice settled in Admin',
            'shippingCity' => $draft->shipping_city,
            'paymentMethod' => $store->currency === 'NPR' ? 'esewa' : 'card',
            'paymentReference' => 'INV-'.str_replace('#', '', $draft->draft_number),
            'shippingMethod' => 'standard',
            'discountAmount' => 0,
            'taxAmount' => 0,
            'total' => $draft->total,
            'note' => $draft->note,
            'customerSignedIn' => true,
        ], $items);

        $draft->update(['status' => 'completed']);

        return $order;
    }

    /** Record an abandoned checkout (used by storefront hooks). */
    public function recordAbandoned(Store $store, array $payload, array $items): AbandonedCheckout
    {
        return DB::transaction(function () use ($store, $payload, $items) {
            $checkout = AbandonedCheckout::create([
                'checkout_number' => $payload['checkoutNumber'] ?? ('#AC-'.strtoupper(substr(uniqid(), -6))),
                'customer_name' => $payload['customerName'] ?? 'Guest Shopper',
                'customer_email' => $payload['customerEmail'] ?? 'guest@example.com',
                'recovery_status' => $payload['recoveryStatus'] ?? 'not_sent',
                'total' => $payload['total'] ?? 0,
                'city' => $payload['city'] ?? null,
                'abandoned_at' => $payload['abandonedAt'] ?? now(),
            ]);
            foreach ($items as $line) {
                $checkout->items()->create([
                    'product_id' => $line['productId'] ?? null,
                    'title' => $line['title'],
                    'sku' => $line['sku'] ?? null,
                    'quantity' => (int) $line['quantity'],
                    'price' => $line['price'],
                ]);
            }

            return $checkout->refresh()->load('items');
        });
    }
}
