<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SeoController extends Controller
{
    public function show(): JsonResponse
    {
        $store = \App\Support\TenantContext::store();

        return response()->json(['seo' => $store->seo_preferences ?? \App\Models\Store::DEFAULT_SEO]);
    }

    /** Mirrors the update_seo_preferences action: patch-merge semantics. */
    public function update(Request $request): JsonResponse
    {
        $store = \App\Support\TenantContext::store();
        $data = $request->validate([
            'siteTitle' => ['sometimes', 'string', 'max:190'],
            'metaDescription' => ['sometimes', 'nullable', 'string', 'max:500'],
            'ogImage' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'faviconLabel' => ['sometimes', 'nullable', 'string', 'max:8'],
            'analyticsId' => ['sometimes', 'nullable', 'string', 'max:60'],
            'passwordProtected' => ['sometimes', 'boolean'],
            'storefrontPassword' => ['sometimes', 'nullable', 'string', 'max:120'],
            'robotsIndex' => ['sometimes', 'boolean'],
            'seoKeywords' => ['sometimes', 'array', 'max:40'],
            'enableLocalBusinessSchema' => ['sometimes', 'boolean'],
        ]);

        $seo = $store->seo_preferences ?? \App\Models\Store::DEFAULT_SEO;
        $seo = array_merge($seo, $data);
        if (isset($data['passwordProtected']) && $data['passwordProtected'] && empty($seo['storefrontPassword'])) {
            return response()->json(['error' => 'A storefront password is required to protect the storefront.'], 422);
        }
        $store->update(['seo_preferences' => $seo]);

        return response()->json(['seo' => $store->refresh()->seo_preferences]);
    }

    /** Nepal-local SEO preset (port of apply_nepal_seo). */
    public function applyNepal(Request $request): JsonResponse
    {
        $store = \App\Support\TenantContext::store();
        $data = $request->validate([
            'category' => ['required', Rule::in([
                'handicrafts_artisan', 'fashion_pashmina', 'tea_coffee_spices',
                'home_decor_ceramics', 'electronics_gadgets', 'beauty_herbal', 'general_retail',
            ])],
            'city' => ['required', 'string', 'max:120'],
            'targetDistricts' => ['sometimes', 'array', 'max:20'],
        ]);

        $engine = app(\App\Services\ActionEngine::class);
        $result = $engine->apply($store, [[
            'type' => 'apply_nepal_seo',
            'category' => $data['category'],
            'city' => $data['city'],
            'targetDistricts' => $data['targetDistricts'] ?? ['Kathmandu', 'Lalitpur', 'Bhaktapur'],
        ]]);

        return response()->json([
            'ok' => $result['results'][0]['ok'] ?? false,
            'seo' => $store->refresh()->seo_preferences,
        ]);
    }
}
