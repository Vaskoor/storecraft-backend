<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\RunsApi;
use Tests\TestCase;

/**
 * The multitenant contract: a user's requests scoped by X-Store-Slug must
 * never see or mutate another store's data — even with known resource ids.
 */
class TenancyIsolationTest extends TestCase
{
    use RefreshDatabase, RunsApi;

    public function test_second_user_cannot_access_private_store(): void
    {
        $this->setUpApi();
        $store = $this->provisionStore('Isolation HQ', 'USD', 'studio_decor');
        $product = $this->authJson('POST', "/api/v1/stores/{$store['slug']}/products", [
            'title' => 'Secret Vase', 'price' => 99,
        ], $store['slug'])->assertCreated()->json('product');

        // second user
        $other = $this->postJson('/api/v1/auth/register', [
            'name' => 'Outsider', 'email' => 'out-'.uniqid().'@storecraft.test', 'password' => 'outsider-pass-1',
        ]);
        $this->token = $other->json('token');

        $this->authJson('GET', "/api/v1/stores/{$store['slug']}/state", store: $store['slug'])
            ->assertStatus(403);
        $this->authJson('GET', "/api/v1/stores/{$store['slug']}/products", store: $store['slug'])
            ->assertStatus(403);
        $this->authJson('GET', "/api/v1/stores/{$store['slug']}/products/{$product['id']}", store: $store['slug'])
            ->assertStatus(403);
        $this->authJson('PATCH', "/api/v1/stores/{$store['slug']}/products/{$product['id']}", ['price' => 1], $store['slug'])
            ->assertStatus(403);
    }

    public function test_store_scoped_queries_never_leak_across_own_stores(): void
    {
        $this->setUpApi();
        $a = $this->provisionStore('Alpha Studio', 'USD', 'studio_decor');
        $b = $this->provisionStore('Beta Studio', 'USD', 'blank_canvas');

        $this->authJson('POST', "/api/v1/stores/{$a['slug']}/products", ['title' => 'Alpha Product', 'price' => 10], $a['slug'])
            ->assertCreated();

        // Store B must not list Alpha's product…
        $list = $this->authJson('GET', "/api/v1/stores/{$b['slug']}/products", store: $b['slug'])->assertOk();
        $this->assertSame([], $list->json('products'));

        // …nor fetch it by id…
        $alphaId = $this->authJson('GET', "/api/v1/stores/{$a['slug']}/products", store: $a['slug'])->json('products.0.id');
        $this->assertNotNull($alphaId);
        $this->authJson('GET', "/api/v1/stores/{$b['slug']}/products/{$alphaId}", store: $b['slug'])
            ->assertStatus(404);

        // …nor count it in state…
        $state = $this->authJson('GET', "/api/v1/stores/{$b['slug']}/state", store: $b['slug'])->assertOk();
        $this->assertSame(0, count($state->json('products')));

        // …nor update/delete it from store B context.
        $this->authJson('DELETE', "/api/v1/stores/{$b['slug']}/products/{$alphaId}", store: $b['slug'])
            ->assertStatus(404);
        $this->assertDatabaseHas('products', ['id' => $alphaId]);
    }

    public function test_tenant_header_required_and_validated(): void
    {
        $this->setUpApi();
        $this->authJson('GET', '/api/v1/stores/studio-decor/products')
            ->assertStatus(400)
            ->assertJsonPath('code', 'TENANT_MISSING');

        $this->authJson('GET', '/api/v1/stores/nope-store/products', store: 'nope-store')
            ->assertStatus(404)
            ->assertJsonPath('code', 'TENANT_NOT_FOUND');
    }

    public function test_direct_model_reads_are_scoped_by_global_scope(): void
    {
        $this->setUpApi();
        $a = $this->provisionStore('Scoped A', 'USD', 'studio_decor');
        $b = $this->provisionStore('Scoped B', 'USD', 'blank_canvas');

        $this->authJson('POST', "/api/v1/stores/{$a['slug']}/products", ['title' => 'Scoped Product', 'price' => 5], $a['slug'])
            ->assertCreated();

        $alphaProduct = Product::where('title', 'Scoped Product')->firstOrFail();

        // Simulate a controller running inside store B's context:
        $bModel = \App\Models\Store::where('slug', $b['slug'])->firstOrFail();
        \App\Support\TenantContext::set($bModel);
        $this->assertNull(Product::find($alphaProduct->id));
        \App\Support\TenantContext::flush();

        $aModel = \App\Models\Store::where('slug', $a['slug'])->firstOrFail();
        \App\Support\TenantContext::set($aModel);
        $this->assertNotNull(Product::find($alphaProduct->id));
        \App\Support\TenantContext::flush();
    }
}
