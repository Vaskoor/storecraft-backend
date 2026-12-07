<?php

namespace App\Services;

use App\Models\BlogPost;
use App\Models\Collection;
use App\Models\Discount;
use App\Models\Domain;
use App\Models\Market;
use App\Models\Metaobject;
use App\Models\Product;
use App\Models\Store;
use App\Models\StorePage;
use App\Models\Theme;
use App\Models\ThemeSection;
use App\Support\TenantContext;
use Illuminate\Support\Str;

/**
 * Server-side execution of the 22 Sidekick mutation action types.
 * Same action names and payload shapes the frontend executes client-side,
 * now backed by the database so changes persist for every device.
 */
class ActionEngine
{
    public function __construct(
        private ThemeService $themes,
        private TenantService $tenants,
    ) {}

    public const TYPES = [
        'build_full_website', 'update_theme_settings', 'publish_theme', 'add_section',
        'update_section', 'remove_section', 'toggle_section_visibility', 'create_product',
        'update_product', 'create_collection', 'create_discount', 'create_page',
        'create_blog_post', 'create_metaobject', 'update_seo_preferences', 'apply_nepal_seo',
        'add_domain', 'set_primary_domain', 'update_checkout_payments', 'switch_currency',
        'set_storefront_visibility', 'navigate',
    ];

    /** @return array{results: array<int, array>, suggestedRoute: ?string} */
    public function apply(Store $store, array $actions): array
    {
        $results = [];
        $suggestedRoute = null;

        foreach ($actions as $action) {
            $type = $action['type'] ?? null;
            if (! $type || ! in_array($type, self::TYPES, true)) {
                $results[] = ['type' => $type ?? 'unknown', 'ok' => false, 'error' => 'Unknown action type'];
                continue;
            }
            try {
                $payload = $action;
                unset($payload['type']);
                $outcome = $this->dispatch($store, $type, $payload);
                $results[] = array_merge(['type' => $type, 'ok' => true], $outcome ?? []);
                if ($type === 'navigate') {
                    $suggestedRoute = $payload['route'] ?? null;
                }
            } catch (\Throwable $e) {
                $results[] = ['type' => $type, 'ok' => false, 'error' => $e->getMessage()];
            }
        }

        return ['results' => $results, 'suggestedRoute' => $suggestedRoute];
    }

    private function dispatch(Store $store, string $type, array $p): ?array
    {
        switch ($type) {
            case 'update_theme_settings':
                $theme = $this->liveTheme($store);
                $settings = $theme->settings ?? [];
                foreach ($p['patch'] ?? [] as $k => $v) {
                    $settings[$k] = $v;
                }
                $theme->update(['settings' => $settings, 'last_saved_at' => now()]);

                return ['themeId' => $theme->id];

            case 'publish_theme':
                $theme = $this->resolveTheme($store, $p['themeIdOrName'] ?? null);
                if (! $theme) {
                    throw new \RuntimeException('Theme not found.');
                }
                $this->themes->publish($theme);

                return ['themeId' => $theme->id, 'role' => 'live'];

            case 'add_section':
                $theme = $this->liveTheme($store);
                $section = $this->themes->addSection($theme, [
                    'templateId' => $p['templateId'] ?? 'home',
                    'sectionType' => $p['sectionType'] ?? 'rich_text',
                    'group' => $p['group'] ?? 'template',
                    'settings' => $p['settings'] ?? [],
                ]);

                return ['sectionId' => $section->section_id];

            case 'update_section':
                $theme = $this->liveTheme($store);
                $sectionId = $p['sectionId'] ?? null;
                if (! $sectionId && ! empty($p['sectionType'])) {
                    $sectionId = $theme->sections()
                        ->where('template_id', $p['templateId'] ?? 'home')
                        ->where('type', $p['sectionType'])
                        ->orderBy('position')->first()?->section_id;
                }
                if (! $sectionId) {
                    throw new \RuntimeException('Section not found.');
                }
                $this->themes->updateSection($theme, $sectionId, ['settings' => $p['settings'] ?? []]);

                return ['sectionId' => $sectionId];

            case 'remove_section':
                $theme = $this->liveTheme($store);
                $sectionId = $p['sectionId'] ?? null;
                if (! $sectionId && ! empty($p['sectionType'])) {
                    $sectionId = $theme->sections()
                        ->where('template_id', $p['templateId'] ?? 'home')
                        ->where('type', $p['sectionType'])
                        ->orderBy('position')->first()?->section_id;
                }
                if (! $sectionId || ! $this->themes->removeSection($theme, $sectionId)) {
                    throw new \RuntimeException('Section not found or locked.');
                }

                return ['sectionId' => $sectionId];

            case 'toggle_section_visibility':
                $theme = $this->liveTheme($store);
                $sectionId = $p['sectionId'] ?? null;
                if (! $sectionId && ! empty($p['sectionType'])) {
                    $sectionId = $theme->sections()
                        ->where('template_id', $p['templateId'] ?? 'home')
                        ->where('type', $p['sectionType'])
                        ->orderBy('position')->first()?->section_id;
                }
                $section = $this->themes->toggleVisibility($theme, $sectionId ?? '', (bool) ($p['visible'] ?? true));
                if (! $section) {
                    throw new \RuntimeException('Section not found.');
                }

                return ['sectionId' => $section->section_id, 'visible' => $section->visible];

            case 'build_full_website':
                return $this->buildFullWebsite($store, $p);

            case 'create_product':
                $product = Product::create([
                    'title' => $p['title'] ?? 'Untitled Product',
                    'handle' => Str::slug($p['title'] ?? '').'-'.Str::lower(Str::random(5)),
                    'description' => $p['description'] ?? null,
                    'category' => $p['category'] ?? null,
                    'vendor' => $p['vendor'] ?? null,
                    'sku' => $p['sku'] ?? ('SC-'.strtoupper(Str::random(8))),
                    'price' => $p['price'] ?? 0,
                    'status' => 'active',
                    'track_inventory' => true,
                ]);
                $loc = $store->locations()->orderByDesc('is_default')->first();
                if ($loc && isset($p['stock'])) {
                    InventoryService::adjust($product, $loc->id, (int) $p['stock'], 'Restock');
                }

                return ['productId' => $product->id];

            case 'update_product':
                $product = $this->resolveProduct($store, $p['productIdOrTitle'] ?? null);
                if (! $product) {
                    throw new \RuntimeException('Product not found.');
                }
                $patch = $p['patch'] ?? [];
                $product->update(collect($patch)->only([
                    'title', 'description', 'status', 'price', 'category', 'vendor',
                ])->filter()->all());

                return ['productId' => $product->id];

            case 'create_collection':
                $collection = Collection::create([
                    'title' => $p['title'] ?? 'New Collection',
                    'handle' => Str::slug($p['title'] ?? '').'-'.Str::lower(Str::random(5)),
                    'description' => $p['description'] ?? null,
                ]);

                return ['collectionId' => $collection->id];

            case 'create_discount':
                $code = strtoupper($p['code'] ?? Str::upper(Str::random(8)));
                $existing = $store->discounts()->where('code', $code)->first();
                if ($existing) {
                    return ['discountId' => $existing->id, 'code' => $existing->code, 'existing' => true];
                }
                $discount = Discount::create([
                    'code' => $code,
                    'title' => $p['title'] ?? null,
                    'type' => in_array($p['discountType'] ?? '', Discount::TYPES, true) ? $p['discountType'] : 'percentage',
                    'value' => $p['value'] ?? 0,
                    'min_subtotal' => $p['minSubtotal'] ?? 0,
                    'active' => true,
                ]);

                return ['discountId' => $discount->id, 'code' => $discount->code];

            case 'create_page':
                $page = StorePage::create([
                    'title' => $p['title'] ?? 'New Page',
                    'handle' => Str::slug($p['title'] ?? '').'-'.Str::lower(Str::random(5)),
                    'template' => in_array($p['template'] ?? '', ['home', 'collection', 'product', 'contact'], true) ? $p['template'] : 'contact',
                    'summary' => $p['summary'] ?? null,
                    'published' => true,
                ]);

                return ['pageId' => $page->id];

            case 'create_blog_post':
                $post = BlogPost::create([
                    'title' => $p['title'] ?? 'Untitled Post',
                    'handle' => Str::slug($p['title'] ?? '').'-'.Str::lower(Str::random(5)),
                    'author' => 'Storecraft Sidekick',
                    'category' => $p['category'] ?? 'News',
                    'excerpt' => $p['excerpt'] ?? null,
                    'published' => true,
                    'published_at' => now(),
                ]);

                return ['postId' => $post->id];

            case 'create_metaobject':
                $mo = Metaobject::create([
                    'definition_type' => $p['definitionType'] ?? 'custom',
                    'handle' => Str::slug($p['displayName'] ?? '').'-'.Str::lower(Str::random(5)),
                    'display_name' => $p['displayName'] ?? 'Entry',
                    'fields' => $p['fields'] ?? [],
                    'status' => 'active',
                ]);

                return ['metaobjectId' => $mo->id];

            case 'update_seo_preferences':
                $seo = $store->seo_preferences ?? [];
                foreach ($p['patch'] ?? [] as $k => $v) {
                    $seo[$k] = $v;
                }
                $store->update(['seo_preferences' => $seo]);

                return ['siteTitle' => $seo['siteTitle'] ?? null];

            case 'apply_nepal_seo':
                return $this->applyNepalSeo($store, $p);

            case 'add_domain':
                $record = DomainService::createRecord($store, $p['domain'] ?? '', $p['domainType'] ?? 'custom');
                if (! empty($p['makePrimary'])) {
                    DomainService::setPrimary($store, $record->id);
                }

                return ['domainId' => $record->id, 'domain' => $record->domain];

            case 'set_primary_domain':
                $domain = $store->domains()->where('domain', DomainService::normalize($p['domain'] ?? ''))->first()
                    ?? $store->domains()->where('domain', $p['domain'] ?? '')->first();
                if (! $domain) {
                    throw new \RuntimeException('Domain not found.');
                }
                DomainService::setPrimary($store, $domain->id);

                return ['domain' => $domain->domain];

            case 'update_checkout_payments':
                $checkout = $store->checkout_settings ?? [];
                foreach ($p['patch'] ?? [] as $k => $v) {
                    $checkout[$k] = $v;
                }
                $store->update(['checkout_settings' => $checkout]);

                return ['taxRatePercent' => $checkout['taxRatePercent'] ?? null];

            case 'switch_currency':
                $this->tenants->switchCurrency($store, $p['currency'] ?? 'USD');

                return ['currency' => $store->refresh()->currency];

            case 'set_storefront_visibility':
                $store->update(['storefront_visibility' => ($p['visibility'] ?? 'public') === 'private' ? 'private' : 'public']);

                return ['visibility' => $store->storefront_visibility];

            case 'navigate':
                return ['route' => $p['route'] ?? 'home'];

            default:
                return null;
        }
    }

    private function buildFullWebsite(Store $store, array $p): array
    {
        $theme = $this->liveTheme($store);
        $settings = $theme->settings ?? [];
        $patch = $p['patch'] ?? $p;
        foreach (['bgColor', 'surfaceColor', 'accentColor', 'textColor', 'displayFont',
            'borderRadius', 'buttonRadius'] as $key) {
            if (isset($patch[$key])) {
                $settings[$key] = $patch[$key];
            }
        }
        $theme->update(['settings' => $settings, 'last_saved_at' => now()]);

        // Hero + story sections
        $hero = $theme->sections()->where('type', 'hero')->orderBy('position')->first();
        if ($hero && (isset($patch['heroHeading']) || isset($patch['heroSubheading']))) {
            $this->themes->updateSection($theme, $hero->section_id, ['settings' => array_filter([
                'heading' => $patch['heroHeading'] ?? null,
                'subheading' => $patch['heroSubheading'] ?? null,
                'buttonLabel' => $patch['heroButtonLabel'] ?? null,
            ], fn ($v) => $v !== null)]);
        }
        $story = $theme->sections()->where('type', 'rich_text')->orderBy('position')->first();
        if ($story && (isset($patch['storyHeading']) || isset($patch['storyBody']))) {
            $this->themes->updateSection($theme, $story->section_id, ['settings' => array_filter([
                'heading' => $patch['storyHeading'] ?? null,
                'body' => $patch['storyBody'] ?? null,
            ], fn ($v) => $v !== null)]);
        }

        // Sample products
        if (! empty($patch['sampleProducts']) && is_array($patch['sampleProducts'])) {
            foreach (array_slice($patch['sampleProducts'], 0, 12) as $sp) {
                Product::create([
                    'title' => $sp['title'] ?? 'Product',
                    'handle' => Str::slug($sp['title'] ?? '').'-'.Str::lower(Str::random(5)),
                    'description' => $sp['description'] ?? null,
                    'category' => $sp['category'] ?? null,
                    'vendor' => $sp['vendor'] ?? $store->name,
                    'sku' => 'SC-'.strtoupper(Str::random(8)),
                    'price' => $sp['price'] ?? 0,
                    'status' => 'active',
                ]);
            }
        }

        // Announcement + countdown + location sections
        if (! empty($patch['announcementText'])) {
            $ann = $theme->sections()->where('type', 'announcement')->orderBy('position')->first();
            if ($ann) {
                $this->themes->updateSection($theme, $ann->section_id, ['settings' => ['announcementText' => $patch['announcementText']]]);
            }
        }

        $seo = $store->seo_preferences ?? [];
        $seo['siteTitle'] = ($p['storeName'] ?? $store->name).' — Online Store';
        $store->update(['seo_preferences' => $seo]);

        return ['themeId' => $theme->id, 'productsCreated' => count($patch['sampleProducts'] ?? [])];
    }

    private function applyNepalSeo(Store $store, array $p): array
    {
        $category = $p['category'] ?? 'general_retail';
        $city = $p['city'] ?? 'Kathmandu';
        $districts = $p['targetDistricts'] ?? ['Kathmandu', 'Lalitpur', 'Bhaktapur'];

        $keywordsByCategory = [
            'handicrafts_artisan' => ["handicrafts in {$city}", 'nepali handicrafts online', 'artisan crafts kathmandu', 'handmade nepal souvenirs'],
            'fashion_pashmina' => ["pashmina shawl {$city}", 'nepal cashmere online', 'pashmina wholesale nepal', 'handloom pashmina'],
            'tea_coffee_spices' => ["nepal tea online {$city}", 'himalayan coffee beans', 'nepali spices online', 'organic tea nepal'],
            'home_decor_ceramics' => ["home decor {$city}", 'nepali ceramics online', 'handmade pottery nepal', 'thimi ceramics buy'],
            'electronics_gadgets' => ["electronics store {$city}", 'gadgets nepal online', 'buy mobile accessories nepal'],
            'beauty_herbal' => ["herbal products nepal", "ayurveda shop {$city}", 'himalayan herbs online', 'organic skincare nepal'],
            'general_retail' => ["online shopping {$city}", 'nepal online store', 'buy online nepal'],
        ];

        $seo = $store->seo_preferences ?? [];
        $seo['nepalBusinessCategory'] = $category;
        $seo['nepalCity'] = $city;
        $seo['targetDistricts'] = array_values($districts);
        $seo['seoKeywords'] = array_values(array_unique(array_merge(
            $seo['seoKeywords'] ?? [],
            $keywordsByCategory[$category] ?? []
        )));
        $seo['enableLocalBusinessSchema'] = true;
        $store->update(['seo_preferences' => $seo]);

        return ['keywords' => $seo['seoKeywords'], 'city' => $city];
    }

    private function liveTheme(Store $store): Theme
    {
        $theme = $store->themes()->where('role', 'live')->first();
        if (! $theme) {
            $theme = $store->themes()->first();
            if (! $theme) {
                throw new \RuntimeException('No theme exists for this store.');
            }
        }

        return $theme;
    }

    private function resolveTheme(Store $store, ?string $idOrName): ?Theme
    {
        if (! $idOrName) {
            return $store->themes()->where('role', 'live')->first();
        }

        return $store->themes()
            ->where('id', $idOrName)
            ->orWhere('name', 'LIKE', $idOrName)
            ->first();
    }

    private function resolveProduct(Store $store, ?string $idOrTitle): ?Product
    {
        if (! $idOrTitle) {
            return null;
        }

        return $store->products()->where('id', $idOrTitle)
            ->orWhere('title', 'LIKE', $idOrTitle)
            ->first();
    }
}
