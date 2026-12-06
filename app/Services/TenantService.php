<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Menu;
use App\Models\Product;
use App\Models\Store;
use App\Models\Theme;
use App\Models\ThemeSection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tenant provisioning — port of createStoreFromTemplate():
 *  - slug from name, domain = slug.myshopify.com by default
 *  - template presets: studio_decor (full seed), himalayan_artisan (NPR
 *    Nepal catalog), fashion_boutique (Dawn theme live), blank_canvas
 *    (empty catalog)
 *  - header/footer sections get the store name + domain footer note
 *  - currency switch applied at the end (convertStoreCurrency semantics)
 */
class TenantService
{
    public function __construct(private CartService $cart) {}

    public function provision(User $owner, array $options): Store
    {
        return DB::transaction(function () use ($owner, $options) {
            $name = trim($options['name'] ?? '') ?: 'New Store';
            $template = $options['templateId'] ?? 'studio_decor';
            $currency = ($options['currency'] ?? 'USD') === 'NPR' ? 'NPR' : 'USD';

            $slug = $this->uniqueSlug($name);
            $domain = trim($options['domain'] ?? '') ?: "{$slug}.myshopify.com";

            $store = Store::create([
                'user_id' => $owner->id,
                'name' => $name,
                'slug' => $slug,
                'store_domain' => $domain,
                'currency' => $currency,
                'store_template' => $template,
                'free_shipping_threshold' => $currency === 'NPR' ? 5000 : 150,
                'seo_preferences' => array_merge(Store::DEFAULT_SEO, [
                    'siteTitle' => "{$name} — Online Store",
                    'faviconLabel' => strtoupper(substr($name, 0, 2)),
                ]),
                'checkout_settings' => array_merge(Store::DEFAULT_CHECKOUT, [
                    'taxRatePercent' => $currency === 'NPR' ? 13 : 8.25,
                ]),
            ]);

            $store->members()->attach($owner->id, ['role' => 'owner']);

            // Provisioning runs outside the tenant middleware, so bind the
            // context manually for the seeding phase (BelongsToTenant needs it).
            \App\Support\TenantContext::set($store);
            try {
                $this->seedTemplate($store, $template, $currency, $domain);
            } finally {
                \App\Support\TenantContext::flush();
            }

            return $store->refresh();
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'new-store';
        $slug = $base;
        $i = 2;
        while (Store::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    private function seedTemplate(Store $store, string $template, string $currency, string $domain): void
    {
        $npr = $currency === 'NPR';
        $scale = $npr ? 130 : 1; // realistic NPR pricing (e.g. $12 → Rs. 1,560)

        $defaultLoc = Location::create([
            'name' => $npr ? 'Kathmandu Studio' : 'Austin Studio',
            'city' => $npr ? 'Kathmandu' : 'Austin',
            'is_default' => true,
        ]);

        $catalog = match ($template) {
            'himalayan_artisan' => [
                ['Hand-Carved Singing Bowl', 16500, 'Sound & Ritual', 'Himalayan Artisan', 'Seven-metal bowl cast by Patan artisans, tuned to a warm F note.'],
                ['Pashmina Shawl — Glacier', 9800, 'Textiles', 'Himalayan Artisan', 'Grade-A cashmere hand-loomed in Kathmandu; feather-light and warm.'],
                ['Thangka Mini Print', 2400, 'Art', 'Himalayan Artisan', 'Museum-quality giclée print of a hand-painted life-tree thangka.'],
                ['Lokta Paper Journal', 1200, 'Stationery', 'Himalayan Artisan', 'Handmade lokta paper, 120 pages, vegetable-dyed cover.'],
            ],
            'fashion_boutique' => [
                ['Linen Camp Shirt', 88, 'Shirts', 'Boutique Atelier', 'Garment-washed European linen with a relaxed camp collar.'],
                ['Selvedge Denim Trousers', 145, 'Denim', 'Boutique Atelier', '14oz Japanese selvedge, straight cut, chain-stitched hem.'],
                ['Silk Twill Scarf', 65, 'Accessories', 'Boutique Atelier', '90cm silk twill, hand-rolled edges, archive print.'],
            ],
            'blank_canvas' => [],
            default => [
                ['Ceramic Studio Vase', 68, 'Ceramics', 'Studio Decor', 'Wheel-thrown stoneware vase with a reactive speckled glaze.'],
                ['Brass Table Lamp', 142, 'Lighting', 'Studio Decor', 'Solid brass base, hand-bent arm, linen-wrapped cord.'],
                ['Linen Throw Blanket', 96, 'Textiles', 'Studio Decor', 'Stonewashed French flax linen throw, generous 140×200cm.'],
                ['Amber Glass Diffuser', 54, 'Fragrance', 'Studio Decor', 'Cold-air diffuser with amber glass reservoir and brass collar.'],
            ],
        };

        foreach ($catalog as [$title, $price, $category, $vendor, $description]) {
            $product = Product::create([
                'title' => $title,
                'handle' => Str::slug($title),
                'description' => $description,
                'category' => $category,
                'vendor' => $vendor,
                'sku' => strtoupper(substr(Str::slug($title), 0, 8)).'-'.strtoupper(Str::random(4)),
                'price' => $npr ? $price : $price * 1.0,
                'cost_per_item' => $npr ? round($price * 0.55, 2) : round($price * 0.55, 2),
                'status' => 'active',
                'image' => null,
                'charge_tax' => true,
                'track_inventory' => true,
                'incoming' => 0,
            ]);
            if ($template !== 'blank_canvas') {
                InventoryService::adjust($product, $defaultLoc->id, random_int(24, 60) * ($npr ? 1 : 1), 'Restock');
            }
        }

        // Themes: one live, one draft (parity with frontend theme presets)
        $accent = $npr ? '#b45309' : '#0f766e';
        Theme::create([
            'name' => $npr ? 'Himalayan Heritage' : 'Studio Horizon',
            'category' => 'default',
            'author' => 'Storecraft',
            'version' => '1.0.0',
            'role' => 'live',
            'description' => 'Default theme provisioned for '.$store->name,
            'settings' => [
                'bgColor' => '#faf7f2',
                'surfaceColor' => '#ffffff',
                'accentColor' => $accent,
                'textColor' => '#1c1917',
                'displayFont' => $npr ? 'Cormorant Garamond' : 'Plus Jakarta Sans',
                'bodyFont' => 'DM Sans',
                'containerWidth' => 1200,
                'sectionSpacing' => 72,
                'borderRadius' => 16,
                'buttonRadius' => 12,
                'cardAspectRatio' => '4/3',
                'buttonStyle' => 'solid',
                'currencySymbol' => $npr ? 'Rs.' : '$',
            ],
            'app_embeds' => [
                ['id' => 'embed-shipping-bar', 'name' => 'Free Shipping Bar', 'category' => 'Conversion', 'enabled' => true,
                    'settings' => ['threshold' => $npr ? 5000 : 150, 'message' => $npr ? 'Free delivery over Rs. 5,000' : 'Free shipping over $150', 'position' => 'bottom-left']],
            ],
            'last_saved_at' => now(),
        ]);
        Theme::create([
            'name' => 'Dawn (Draft)',
            'category' => 'default',
            'author' => 'Storecraft',
            'role' => 'draft',
            'description' => 'Clean starter template',
            'settings' => [
                'bgColor' => '#ffffff', 'surfaceColor' => '#f6f6f6', 'accentColor' => '#111111',
                'textColor' => '#121212', 'displayFont' => 'DM Sans', 'bodyFont' => 'DM Sans',
                'containerWidth' => 1200, 'sectionSpacing' => 64, 'borderRadius' => 8, 'buttonRadius' => 8,
                'currencySymbol' => $npr ? 'Rs.' : '$',
            ],
            'app_embeds' => [],
            'last_saved_at' => now(),
        ]);

        $liveTheme = Theme::where('role', 'live')->first();

        $sections = [
            ['header', 'Header', [
                'brandName' => $store->name, 'showSearch' => true, 'showAccount' => true, 'showCart' => true, 'stickyHeader' => true,
            ]],
            ['announcement', 'Announcement', [
                'announcementText' => $npr ? 'Free delivery in the Valley over Rs. 5,000' : 'Free shipping on orders over $150',
            ]],
            ['hero', 'Hero', [
                'heading' => $npr ? 'Handcrafted in the Himalaya' : 'Goods for a considered home',
                'subheading' => $npr ? 'Artisan objects from Kathmandu studios, shipped across Nepal.' : 'Small-batch objects, made well and shipped free over $150.',
                'buttonLabel' => 'Shop the collection', 'alignment' => 'center',
            ]],
            ['featured_collection', 'Featured Collection', ['heading' => 'Bestsellers', 'productCount' => 4, 'showPrices' => true, 'showQuickAdd' => true]],
            ['rich_text', 'Our Story', ['heading' => 'Our story', 'body' => 'Every piece is made in small batches by makers we know by name.']],
            ['newsletter', 'Newsletter', ['heading' => 'Join the list', 'body' => 'Drops, restocks and studio notes. No spam.']],
            ['footer', 'Footer', [
                'brandName' => $store->name,
                'footerNote' => "{$domain} · Powered by Storecraft Studio",
                'showPaymentIcons' => $npr,
            ]],
        ];

        $position = 0;
        foreach ($sections as [$type, $label, $settings]) {
            ThemeSection::create([
                'theme_id' => $liveTheme->id,
                'template_id' => 'home',
                'section_id' => 'seed-'.Str::kebab($type).'-'.Str::lower(Str::random(6)),
                'type' => $type,
                'label' => $label,
                'group' => $type === 'header' ? 'header' : ($type === 'footer' ? 'footer' : 'template'),
                'position' => $position++,
                'visible' => true,
                'locked' => $type === 'header',
                'settings' => $settings,
                'blocks' => [],
            ]);
        }

        Menu::create(['title' => 'Main menu', 'handle' => 'main-menu']);
        Menu::create(['title' => 'Footer menu', 'handle' => 'footer-menu']);

        $store->update(['store_domain' => $domain]);
    }

    /** Port of convertStoreCurrency(): switch currency + tax defaults + symbols + threshold. */
    public function switchCurrency(Store $store, string $next): Store
    {
        $next = $next === 'NPR' ? 'NPR' : 'USD';
        $sym = $next === 'NPR' ? 'Rs.' : '$';
        $nextThreshold = $next === 'NPR' ? 5000 : 150;
        $nextTax = $next === 'NPR' ? 13 : 8.25;

        return DB::transaction(function () use ($store, $next, $sym, $nextThreshold, $nextTax) {
            $checkout = $store->checkout_settings ?? [];
            $checkout['taxRatePercent'] = $nextTax;

            $store->update([
                'currency' => $next,
                'free_shipping_threshold' => $nextThreshold,
                'checkout_settings' => $checkout,
            ]);

            foreach ($store->themes as $theme) {
                $settings = $theme->settings ?? [];
                $settings['currencySymbol'] = $sym;
                $embeds = $theme->app_embeds ?? [];
                foreach ($embeds as $i => $e) {
                    if (($e['id'] ?? '') === 'embed-shipping-bar') {
                        $embeds[$i]['settings']['threshold'] = $nextThreshold;
                    }
                }
                $theme->update(['settings' => $settings, 'app_embeds' => $embeds]);
            }

            return $store->refresh();
        });
    }
}
