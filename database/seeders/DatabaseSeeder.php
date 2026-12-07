<?php

namespace Database\Seeders;

use App\Models\Discount;
use App\Models\User;
use App\Services\OrderService;
use App\Services\TenantService;
use Illuminate\Database\Seeder;

/**
 * Demo data: one merchant, two tenant stores (USD + NPR), live catalog,
 * themes, discounts and a few real orders placed through the OrderService
 * so the analytics engine has honest numbers to aggregate.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = app(TenantService::class);

        $demo = User::firstOrCreate(
            ['email' => 'demo@storecraft.test'],
            ['name' => 'Demo Merchant', 'password' => 'demo-password-123']
        );

        $studio = $tenant->provision($demo, [
            'name' => 'Studio Decor',
            'currency' => 'USD',
            'templateId' => 'studio_decor',
        ]);

        $artisan = $tenant->provision($demo, [
            'name' => 'Himalayan Artisan',
            'currency' => 'NPR',
            'templateId' => 'himalayan_artisan',
        ]);

        foreach ([$studio, $artisan] as $store) {
            // Seeding runs outside the tenant middleware — bind context so
            // the BelongsToTenant scope stamps store_id on every create.
            \App\Support\TenantContext::set($store);
            try {
                Discount::create([
                    'code' => 'WELCOME10',
                    'title' => '10% welcome discount',
                    'type' => 'percentage',
                    'value' => 10,
                    'min_subtotal' => $store->currency === 'NPR' ? 2000 : 50,
                    'active' => true,
                ]);
                Discount::create([
                    'code' => 'SHIPFREE',
                    'title' => 'Free standard shipping',
                    'type' => 'free_shipping',
                    'value' => 0,
                    'min_subtotal' => 0,
                    'active' => true,
                ]);

                // Two real orders through the same placement pipeline the API uses.
                $orders = app(OrderService::class);
                $products = $store->products()->with('levels')->get();
                if ($products->count() >= 2) {
                    [$a, $b] = [$products->get(0), $products->get(1)];
                    $orders->place($store, [
                        'customerName' => 'Sita Sharma',
                        'customerEmail' => 'sita@example.com',
                        'shippingCity' => $store->currency === 'NPR' ? 'Kathmandu, NP' : 'Austin, TX',
                        'paymentMethod' => $store->currency === 'NPR' ? 'esewa' : 'card',
                        'shippingMethod' => 'standard',
                        'customerSignedIn' => true,
                        'total' => (float) $a->price + (float) $b->price,
                    ], [
                        ['productId' => $a->id, 'title' => $a->title, 'sku' => $a->sku, 'quantity' => 1, 'price' => (float) $a->price],
                        ['productId' => $b->id, 'title' => $b->title, 'sku' => $b->sku, 'quantity' => 1, 'price' => (float) $b->price],
                    ]);
                    $orders->place($store, [
                        'customerName' => 'Rohan Gurung',
                        'customerEmail' => 'rohan@example.com',
                        'shippingCity' => $store->currency === 'NPR' ? 'Pokhara, NP' : 'Denver, CO',
                        'paymentMethod' => 'cod',
                        'shippingMethod' => 'express',
                        'total' => (float) $a->price * 2,
                    ], [
                        ['productId' => $a->id, 'title' => $a->title, 'sku' => $a->sku, 'quantity' => 2, 'price' => (float) $a->price],
                    ]);
                }
            } finally {
                \App\Support\TenantContext::flush();
            }
        }

        $this->command?->info('Seeded: demo@storecraft.test / demo-password-123 — stores: studio-decor (USD), himalayan-artisan (NPR)');
    }
}
