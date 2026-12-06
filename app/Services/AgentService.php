<?php

namespace App\Services;

use App\Models\AgentRun;
use App\Models\Store;
use Illuminate\Support\Facades\Http;

/**
 * AI Sidekick agent service — keeps the exact /api/agent contract of the
 * original Express server (prompt / history / storeSnapshot / currentRoute
 * in; reply + hydrated actions out), backed by Gemini. Without an API key
 * it runs in deterministic MOCK mode so the whole pipeline stays testable.
 */
class AgentService
{
    public const SYSTEM_INSTRUCTION = <<<'TXT'
You are Storecraft Sidekick, an expert Store & Website Builder Agent embedded inside Storecraft Studio.
Inspect the merchant's current store snapshot and translate their request into concrete JSON mutation actions.
Return JSON: {"reply": string, "actions": [{"type": string, "payloadJson": string}]}.
Valid action types: build_full_website, update_theme_settings, publish_theme, add_section, update_section,
remove_section, toggle_section_visibility, create_product, update_product, create_collection, create_discount,
create_page, create_blog_post, create_metaobject, update_seo_preferences, apply_nepal_seo, add_domain,
set_primary_domain, update_checkout_payments, switch_currency, set_storefront_visibility, navigate.
TXT;

    public static function configured(): bool
    {
        $key = trim((string) config('services.gemini.key', ''));

        return $key !== '' && $key !== 'MY_GEMINI_API_KEY';
    }

    public function ask(Store $store, $user, string $prompt, array $history = [], ?string $storeSnapshot = null, ?string $currentRoute = null): AgentRun
    {
        if (! self::configured()) {
            return $this->mockRun($store, $user, $prompt);
        }

        $recent = collect($history)->slice(-6)
            ->map(fn ($m) => (($m['role'] ?? 'user') === 'user' ? 'Merchant' : 'Sidekick').': '.($m['text'] ?? ''))
            ->implode("\n");

        $userContent = collect([
            'Current Admin Route: '.($currentRoute ?? 'home'),
            'Current Store Snapshot:',
            $storeSnapshot ?? $this->snapshot($store),
            $recent ? "Recent Conversation:\n{$recent}" : '',
            'Merchant Request: '.trim($prompt),
        ])->filter()->implode("\n\n");

        try {
            $response = Http::withHeaders(['User-Agent' => 'storecraft-backend'])
                ->timeout(60)
                ->post('https://generativelanguage.googleapis.com/v1beta/models/'.config('services.gemini.model').':generateContent?key='.config('services.gemini.key'), [
                    'systemInstruction' => ['parts' => [['text' => self::SYSTEM_INSTRUCTION]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $userContent]]]],
                    'generationConfig' => ['responseMimeType' => 'application/json'],
                ]);

            if (! $response->successful()) {
                throw new \RuntimeException('Gemini API HTTP '.$response->status());
            }

            $text = $response->json('candidates.0.content.parts.0.text') ?? '';
            $parsed = json_decode(trim($text), true);
            if (! is_array($parsed)) {
                throw new \RuntimeException('Empty or invalid model response.');
            }

            $actions = [];
            foreach ($parsed['actions'] ?? [] as $item) {
                $payload = is_string($item['payloadJson'] ?? null)
                    ? json_decode($item['payloadJson'], true)
                    : ($item['payloadJson'] ?? []);
                if (is_array($payload)) {
                    $actions[] = array_merge(['type' => $item['type']], $payload);
                }
            }

            return AgentRun::create([
                'user_id' => $user?->id,
                'prompt' => $prompt,
                'reply' => $parsed['reply'] ?? 'Applied requested changes.',
                'actions' => $actions,
                'status' => 'completed',
            ]);
        } catch (\Throwable $e) {
            return AgentRun::create([
                'user_id' => $user?->id,
                'prompt' => $prompt,
                'reply' => null,
                'actions' => [],
                'status' => 'failed',
                'error' => $e->getMessage(),
            ]);
        }
    }

    /** Deterministic offline mode: keyword-driven so QA needs no external API. */
    private function mockRun(Store $store, $user, string $prompt): AgentRun
    {
        $p = strtolower($prompt);
        $actions = [];

        if (str_contains($p, 'discount') || str_contains($p, 'coupon')) {
            $actions[] = ['type' => 'create_discount', 'code' => 'SIDEKICK10', 'discountType' => 'percentage', 'value' => 10, 'title' => 'Sidekick 10% off'];
        }
        if (str_contains($p, 'product')) {
            $actions[] = ['type' => 'create_product', 'title' => 'Sidekick Feature Piece', 'price' => $store->currency === 'NPR' ? 3500 : 45, 'category' => 'Featured'];
        }
        if (str_contains($p, 'dark') || str_contains($p, 'theme') || str_contains($p, 'color')) {
            $actions[] = ['type' => 'update_theme_settings', 'patch' => ['bgColor' => '#101014', 'surfaceColor' => '#1b1b22', 'textColor' => '#f5f5f4', 'accentColor' => '#25f4ee']];
        }
        if (str_contains($p, 'private')) {
            $actions[] = ['type' => 'set_storefront_visibility', 'visibility' => 'private'];
        }
        if (str_contains($p, 'npr') || str_contains($p, 'rupees') || str_contains($p, 'rs.')) {
            $actions[] = ['type' => 'switch_currency', 'currency' => 'NPR'];
        }
        if ($actions === []) {
            $actions[] = ['type' => 'navigate', 'route' => 'home'];
        }

        return AgentRun::create([
            'user_id' => $user?->id,
            'prompt' => $prompt,
            'reply' => 'Mock mode (no GEMINI_API_KEY configured): prepared '.count($actions).' action(s) from your request.',
            'actions' => $actions,
            'status' => 'mocked',
        ]);
    }

    public function snapshot(Store $store): string
    {
        return json_encode([
            'store' => [
                'name' => $store->name,
                'slug' => $store->slug,
                'currency' => $store->currency,
                'visibility' => $store->storefront_visibility,
            ],
            'productCount' => $store->products()->count(),
            'orderCount' => $store->orders()->count(),
            'discountCount' => $store->discounts()->count(),
            'liveTheme' => $store->themes()->where('role', 'live')->first()?->name,
        ], JSON_PRETTY_PRINT);
    }
}
