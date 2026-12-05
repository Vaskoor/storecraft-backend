<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\TenantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StoreController extends Controller
{
    public function __construct(private TenantService $tenants) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $stores = $user->stores()->get()
            ->merge($user->memberships()->get())
            ->unique('id')->values();

        return response()->json([
            'stores' => $stores->map(fn (Store $s) => $this->storeArray($s))->values(),
        ]);
    }

    /** Provision a new tenant store from a template. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'currency' => ['required', Rule::in(['USD', 'NPR'])],
            'templateId' => ['required', Rule::in(['studio_decor', 'himalayan_artisan', 'fashion_boutique', 'blank_canvas'])],
            'domain' => ['nullable', 'string', 'max:190'],
        ]);

        $store = $this->tenants->provision($request->user(), $data);

        return response()->json(['store' => $this->storeArray($store)], 201);
    }

    public function state(Request $request): JsonResponse
    {
        $store = \App\Support\TenantContext::store();

        return response()->json($this->fullState($store));
    }

    public function update(Request $request): JsonResponse
    {
        $store = \App\Support\TenantContext::store();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'storefrontVisibility' => ['sometimes', Rule::in(['public', 'private'])],
            'currency' => ['sometimes', Rule::in(['USD', 'NPR'])],
            'domain' => ['sometimes', 'string', 'max:190'],
        ]);

        if (array_key_exists('currency', $data) && $data['currency'] !== $store->currency) {
            $this->tenants->switchCurrency($store, $data['currency']);
        }
        $patch = collect($data)->only(['name', 'storefront_visibility', 'store_domain'])
            ->mapWithKeys(fn ($v, $k) => [
                $k === 'storefrontVisibility' ? 'storefront_visibility' : ($k === 'domain' ? 'store_domain' : $k) => $v,
            ])->all();
        if ($patch !== []) {
            $store->update($patch);
        }

        return response()->json(['store' => $this->storeArray($store->refresh())]);
    }

    public function storeArray(Store $s): array
    {
        return [
            'id' => $s->id,
            'name' => $s->name,
            'slug' => $s->slug,
            'storeDomain' => $s->store_domain,
            'currency' => $s->currency,
            'storefrontVisibility' => $s->storefront_visibility,
            'storeTemplate' => $s->store_template,
            'freeShippingThreshold' => (float) $s->free_shipping_threshold,
            'productCount' => $s->products()->count(),
            'orderCount' => $s->orders()->count(),
        ];
    }

    /** The full StoreState aggregate — one snapshot of everything in this store. */
    public function fullState(Store $s): array
    {
        $liveTheme = $s->themes()->with('sections')->where('role', 'live')->first();

        return [
            'id' => $s->id,
            'storeName' => $s->name,
            'storeDomain' => $s->store_domain,
            'storefrontVisibility' => $s->storefront_visibility,
            'currency' => $s->currency,
            'storeTemplate' => $s->store_template,
            'freeShippingThreshold' => (float) $s->free_shipping_threshold,
            'seoPreferences' => $s->seo_preferences,
            'checkoutSettings' => $s->checkout_settings,
            'domains' => $s->domains->map(fn ($d) => [
                'id' => $d->id, 'domain' => $d->domain, 'type' => $d->type, 'status' => $d->status,
                'sslStatus' => $d->ssl_status, 'isPrimary' => (bool) $d->is_primary,
                'dnsRecords' => $d->dns_records,
            ]),
            'themes' => $s->themes->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'role' => $t->role, 'settings' => $t->settings,
                'appEmbeds' => $t->app_embeds,
            ]),
            'activeTheme' => $liveTheme ? [
                'id' => $liveTheme->id,
                'name' => $liveTheme->name,
                'settings' => $liveTheme->settings,
                'appEmbeds' => $liveTheme->app_embeds,
                'sectionsByTemplate' => collect(['home', 'product', 'collection', 'contact'])
                    ->mapWithKeys(fn ($tpl) => [$tpl => $liveTheme->sections
                        ->where('template_id', $tpl)->values()->map(fn ($sec) => [
                            'id' => $sec->section_id, 'type' => $sec->type, 'label' => $sec->label,
                            'group' => $sec->group, 'position' => $sec->position,
                            'visible' => (bool) $sec->visible, 'locked' => (bool) $sec->locked,
                            'settings' => $sec->settings, 'blocks' => $sec->blocks,
                        ])->all()])->all(),
            ] : null,
            'products' => $s->products()->with('levels')->get()->map(fn ($p) => $p->toCatalogArray())->values(),
            'collections' => $s->collections->map(fn ($c) => [
                'id' => $c->id, 'title' => $c->title, 'handle' => $c->handle,
                'description' => $c->description, 'productIds' => $c->products()->pluck('products.id'),
            ]),
            'customers' => $s->customers->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'city' => $c->city,
                'ordersCount' => $c->orders_count, 'totalSpent' => (float) $c->total_spent,
            ]),
            'orders' => $s->orders()->with('items')->get()->map(fn ($o) => self::orderArray($o)),
            'discounts' => $s->discounts->map(fn ($d) => [
                'id' => $d->id, 'code' => $d->code, 'title' => $d->title, 'type' => $d->type,
                'value' => (float) $d->value, 'minSubtotal' => (float) $d->min_subtotal,
                'usageCount' => $d->usage_count, 'active' => (bool) $d->active,
            ]),
            'locations' => $s->locations->map(fn ($l) => [
                'id' => $l->id, 'name' => $l->name, 'city' => $l->city, 'isDefault' => (bool) $l->is_default,
            ]),
            'markets' => $s->markets->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'countryCode' => $m->country_code,
                'currency' => $m->currency, 'active' => (bool) $m->active,
            ]),
            'pages' => $s->pages->map(fn ($p) => [
                'id' => $p->id, 'title' => $p->title, 'handle' => $p->handle,
                'template' => $p->template, 'published' => (bool) $p->published, 'summary' => $p->summary,
            ]),
            'blogPosts' => $s->blogPosts->map(fn ($b) => [
                'id' => $b->id, 'title' => $b->title, 'handle' => $b->handle,
                'category' => $b->category, 'excerpt' => $b->excerpt, 'published' => (bool) $b->published,
            ]),
            'menus' => $s->menus->load('items')->map(fn ($m) => [
                'id' => $m->id, 'title' => $m->title, 'handle' => $m->handle,
                'items' => $m->items->map(fn ($i) => ['id' => $i->id, 'label' => $i->label, 'target' => $i->target]),
            ]),
            'metaobjects' => $s->metaobjects->map(fn ($m) => [
                'id' => $m->id, 'definitionType' => $m->definition_type,
                'displayName' => $m->display_name, 'fields' => $m->fields,
            ]),
        ];
    }

    public static function orderArray($o): array
    {
        return [
            'id' => $o->id,
            'orderNumber' => $o->order_number,
            'customerName' => $o->customer_name,
            'customerEmail' => $o->customer_email,
            'paymentStatus' => $o->payment_status,
            'paymentMethod' => $o->payment_method,
            'fulfillmentStatus' => $o->fulfillment_status,
            'shippingMethod' => $o->shipping_method,
            'discountCode' => $o->discount_code,
            'discountAmount' => (float) $o->discount_amount,
            'taxAmount' => (float) $o->tax_amount,
            'total' => (float) $o->total,
            'shippingCity' => $o->shipping_city,
            'placedAt' => $o->placed_at?->toISOString(),
            'items' => $o->items->map(fn ($i) => [
                'productId' => $i->product_id, 'variantId' => $i->variant_id,
                'title' => $i->title, 'sku' => $i->sku,
                'quantity' => $i->quantity, 'price' => (float) $i->price,
            ]),
        ];
    }
}
