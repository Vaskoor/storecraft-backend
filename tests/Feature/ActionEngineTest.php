<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Services\ActionEngine;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The 22-action engine: provisioning, section ops, theme patches,
 * currency switch, Nepal SEO keywords, unknown-action handling.
 */
class ActionEngineTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;
    private ActionEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create();
        $this->store = app(TenantService::class)->provision($user, [
            'name' => 'Engine Store', 'currency' => 'USD', 'templateId' => 'studio_decor',
        ]);
        \App\Support\TenantContext::set($this->store);
        $this->engine = app(ActionEngine::class);
    }

    protected function tearDown(): void
    {
        \App\Support\TenantContext::flush();
        parent::tearDown();
    }

    public function test_create_product_and_update_product(): void
    {
        $r = $this->engine->apply($this->store, [
            ['type' => 'create_product', 'title' => 'Engine Mug', 'price' => 24, 'stock' => 30, 'category' => 'Ceramics'],
        ]);
        $this->assertTrue($r['results'][0]['ok']);
        $product = $this->store->products()->where('title', 'Engine Mug')->first();
        $this->assertNotNull($product);
        $this->assertSame(30, $product->totalAvailable());

        $r = $this->engine->apply($this->store, [
            ['type' => 'update_product', 'productIdOrTitle' => 'Engine Mug', 'patch' => ['price' => 29, 'status' => 'draft']],
        ]);
        $this->assertTrue($r['results'][0]['ok']);
        $this->assertSame('29.00', (string) $product->refresh()->price);
        $this->assertSame('draft', $product->status);
    }

    public function test_add_update_and_remove_section(): void
    {
        $r = $this->engine->apply($this->store, [
            ['type' => 'add_section', 'sectionType' => 'testimonials', 'settings' => ['heading' => 'Loved by studios']],
        ]);
        $sectionId = $r['results'][0]['sectionId'] ?? null;
        $this->assertNotNull($sectionId);

        $r = $this->engine->apply($this->store, [
            ['type' => 'update_section', 'sectionId' => $sectionId, 'settings' => ['heading' => 'Loved everywhere']],
        ]);
        $this->assertTrue($r['results'][0]['ok']);
        $section = \App\Models\ThemeSection::where('section_id', $sectionId)->first();
        $this->assertSame('Loved everywhere', $section->settings['heading']);

        $r = $this->engine->apply($this->store, [
            ['type' => 'toggle_section_visibility', 'sectionId' => $sectionId, 'visible' => false],
        ]);
        $this->assertFalse((bool) $section->refresh()->visible);

        $r = $this->engine->apply($this->store, [
            ['type' => 'remove_section', 'sectionId' => $sectionId],
        ]);
        $this->assertTrue($r['results'][0]['ok']);
        $this->assertNull(\App\Models\ThemeSection::where('section_id', $sectionId)->first());
    }

    public function test_locked_header_section_cannot_be_removed(): void
    {
        $header = $this->store->themes()->where('role', 'live')->first()->sections()->where('type', 'header')->first();
        $r = $this->engine->apply($this->store, [
            ['type' => 'remove_section', 'sectionId' => $header->section_id],
        ]);
        $this->assertFalse($r['results'][0]['ok']);
        $this->assertNotNull($header->refresh()->id);
    }

    public function test_update_theme_settings_patches_and_publishes(): void
    {
        $r = $this->engine->apply($this->store, [
            ['type' => 'update_theme_settings', 'patch' => ['accentColor' => '#25f4ee', 'buttonRadius' => 20]],
        ]);
        $this->assertTrue($r['results'][0]['ok']);
        $theme = $this->store->themes()->where('role', 'live')->first();
        $this->assertSame('#25f4ee', $theme->settings['accentColor']);
        // patch-merge keeps the untouched keys
        $this->assertArrayHasKey('bgColor', $theme->settings);

        $r = $this->engine->apply($this->store, [
            ['type' => 'publish_theme', 'themeIdOrName' => 'Dawn (Draft)'],
        ]);
        $this->assertTrue($r['results'][0]['ok']);
        $dawn = $this->store->themes()->where('name', 'Dawn (Draft)')->first();
        $this->assertSame('live', $dawn->refresh()->role);
    }

    public function test_switch_currency_matches_convert_store_currency(): void
    {
        $r = $this->engine->apply($this->store, [
            ['type' => 'switch_currency', 'currency' => 'NPR'],
        ]);
        $this->assertTrue($r['results'][0]['ok']);
        $store = $this->store->refresh();
        $this->assertSame('NPR', $store->currency);
        $this->assertSame(5000.0, (float) $store->free_shipping_threshold);
        $this->assertSame(13, $store->checkout_settings['taxRatePercent']);
        $embeds = $store->themes()->where('role', 'live')->first()->app_embeds;
        $this->assertSame(5000, $embeds[0]['settings']['threshold']);
    }

    public function test_create_discount_page_post_metaobject(): void
    {
        $r = $this->engine->apply($this->store, [
            ['type' => 'create_discount', 'code' => 'ENGINE15', 'discountType' => 'percentage', 'value' => 15, 'minSubtotal' => 100],
            ['type' => 'create_page', 'title' => 'About the Studio', 'template' => 'contact'],
            ['type' => 'create_blog_post', 'title' => 'New collection drop', 'excerpt' => 'Fresh pieces'],
            ['type' => 'create_metaobject', 'definitionType' => 'testimonial', 'displayName' => 'Priya K', 'fields' => ['quote' => 'Beautiful work']],
        ]);
        $this->assertTrue(collect($r['results'])->every(fn ($x) => $x['ok']));
        $this->assertNotNull($this->store->discounts()->where('code', 'ENGINE15')->first());
        $this->assertNotNull($this->store->pages()->where('title', 'About the Studio')->first());
        $this->assertNotNull($this->store->blogPosts()->where('title', 'New collection drop')->first());
        $this->assertNotNull($this->store->metaobjects()->where('display_name', 'Priya K')->first());
    }

    public function test_nepal_seo_keywords_and_domains(): void
    {
        $r = $this->engine->apply($this->store, [
            ['type' => 'apply_nepal_seo', 'category' => 'handicrafts_artisan', 'city' => 'Kathmandu'],
            ['type' => 'add_domain', 'domain' => 'studio.myshopify.com', 'domainType' => 'tenant'],
            ['type' => 'add_domain', 'domain' => 'https://MyStudio.com/path', 'domainType' => 'custom', 'makePrimary' => true],
        ]);
        $seo = $this->store->refresh()->seo_preferences;
        $this->assertSame('handicrafts_artisan', $seo['nepalBusinessCategory']);
        $this->assertContains('handicrafts in Kathmandu', $seo['seoKeywords']);
        $this->assertTrue($seo['enableLocalBusinessSchema']);

        $domains = $this->store->domains()->get();
        $this->assertSame('connected', $domains->firstWhere('type', 'tenant')->status);
        $custom = $domains->firstWhere('type', 'custom');
        $this->assertSame('mystudio.com', $custom->domain); // normalized: no scheme, no path, lowercased
        $this->assertSame('dns_pending', $custom->status);
        $this->assertTrue((bool) $custom->refresh()->is_primary);

        // verify custom domain
        $r = $this->engine->apply($this->store, [
            ['type' => 'navigate', 'route' => 'settings'],
        ]);
        $this->assertSame('settings', $r['suggestedRoute']);
    }

    public function test_unknown_action_reports_error_without_throwing(): void
    {
        $r = $this->engine->apply($this->store, [
            ['type' => 'make_it_rain', 'payloadJson' => '{}'],
        ]);
        $this->assertFalse($r['results'][0]['ok']);
        $this->assertStringContainsString('Unknown action type', $r['results'][0]['error']);
    }

    public function test_build_full_website_updates_theme_products_and_seo(): void
    {
        $r = $this->engine->apply($this->store, [
            ['type' => 'build_full_website',
                'storeName' => 'Engine Store',
                'heroHeading' => 'Crafted slow',
                'heroSubheading' => 'Small-batch ceramics',
                'accentColor' => '#b45309',
                'sampleProducts' => [
                    ['title' => 'Build Vase', 'price' => 70, 'category' => 'Ceramics'],
                    ['title' => 'Build Bowl', 'price' => 45, 'category' => 'Ceramics'],
                ]],
        ]);
        $this->assertTrue($r['results'][0]['ok']);
        $this->assertSame(2, $r['results'][0]['productsCreated']);
        $hero = $this->store->themes()->where('role', 'live')->first()->sections()->where('type', 'hero')->first();
        $this->assertSame('Crafted slow', $hero->settings['heading']);
        $this->assertSame('#b45309', $this->store->themes()->where('role', 'live')->first()->settings['accentColor']);
        $this->assertDatabaseHas('products', ['title' => 'Build Vase']);
    }
}
