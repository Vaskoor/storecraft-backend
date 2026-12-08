<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\RunsApi;
use Tests\TestCase;

class GraphQLTest extends TestCase
{
    use RefreshDatabase, RunsApi;

    public function test_store_and_products_queries(): void
    {
        $this->setUpApi();
        $store = $this->provisionStore('GQL Store', 'USD', 'studio_decor');

        $res = $this->authJson('POST', '/api/v1/graphql', [
            'query' => 'query { store { name slug currency productCount } products(first: 3) { title price stockHealth } }',
        ], store: $store['slug'])->assertOk();

        $this->assertSame('GQL Store', $res->json('data.store.name'));
        $this->assertSame('USD', $res->json('data.store.currency'));
        $this->assertNotEmpty($res->json('data.products'));
        $this->assertArrayNotHasKey('errors', $res->json());
    }

    public function test_place_order_mutation_moves_inventory(): void
    {
        $this->setUpApi();
        $store = $this->provisionStore('GQL Orders', 'USD', 'studio_decor');
        $products = $this->authJson('GET', "/api/v1/stores/{$store['slug']}/products", store: $store['slug'])->json('products');
        $product = $products[0];

        $res = $this->authJson('POST', '/api/v1/graphql', [
            'query' => 'mutation Place($name: String!, $email: String!, $items: [OrderItemInput!]!) { placeOrder(customerName: $name, customerEmail: $email, items: $items) { orderNumber paymentStatus total items { title quantity } } }',
            'variables' => [
                'name' => 'GQL Buyer', 'email' => 'gql@example.com',
                'items' => [['productId' => $product['id'], 'quantity' => 2]],
            ],
        ], store: $store['slug'])->assertOk();

        $this->assertSame('#1049', $res->json('data.placeOrder.orderNumber'));
        $this->assertSame('paid', $res->json('data.placeOrder.paymentStatus'));
        $this->assertCount(1, $res->json('data.placeOrder.items'));

        $after = $this->authJson('GET', "/api/v1/stores/{$store['slug']}/products/{$product['id']}", store: $store['slug'])->json('product');
        $this->assertSame($product['totalAvailable'] - 2, $after['totalAvailable']);
    }

    public function test_apply_action_mutation_runs_engine(): void
    {
        $this->setUpApi();
        $store = $this->provisionStore('GQL Actions', 'USD', 'studio_decor');

        $res = $this->authJson('POST', '/api/v1/graphql', [
            'query' => 'mutation { applyAction(action: { type: "create_discount", payload: "{\"code\":\"GQL20\",\"discountType\":\"percentage\",\"value\":20}" }) }',
        ], store: $store['slug'])->assertOk();

        $summary = json_decode($res->json('data.applyAction'), true);
        $this->assertTrue($summary['ok']);
        $discounts = $this->authJson('GET', "/api/v1/stores/{$store['slug']}/discounts", store: $store['slug'])->json('discounts');
        $this->assertNotNull(collect($discounts)->firstWhere('code', 'GQL20'));
    }

    public function test_graphql_requires_auth_and_tenant(): void
    {
        $this->postJson('/api/v1/graphql', ['query' => '{ store { name } }'])->assertStatus(401);
        $this->setUpApi();
        $this->authJson('POST', '/api/v1/graphql', ['query' => '{ store { name } }'])->assertStatus(400);
    }
}
