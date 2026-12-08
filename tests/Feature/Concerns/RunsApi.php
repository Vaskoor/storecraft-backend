<?php

namespace Tests\Feature\Concerns;

use App\Models\User;

/**
 * Shared setup for API tests: register a user, obtain a bearer token,
 * provision a store through the public API, and wrap requests with
 * the tenant header.
 */
trait RunsApi
{
    protected User $user;
    protected string $token;
    protected array $stores = [];

    protected function setUpApi(): void
    {
        $reg = $this->postJson('/api/v1/auth/register', [
            'name' => 'QA Merchant',
            'email' => 'qa-'.uniqid().'@storecraft.test',
            'password' => 'qa-password-123',
        ]);
        $this->token = $reg->json('token');
        $this->user = User::find($reg->json('user.id'));
    }

    protected function authJson(string $method, string $uri, array $data = [], ?string $store = null)
    {
        // RequestGuards cache the first resolved user for the life of the
        // process — flush so each test request authenticates from its own token.
        $this->app->make('auth')->forgetGuards();

        $headers = ['Authorization' => "Bearer {$this->token}"];
        if ($store) {
            $headers['X-Store-Slug'] = $store;
        }

        return $this->json($method, $uri, $data, $headers);
    }

    protected function provisionStore(string $name = 'QA Store', string $currency = 'USD', string $template = 'blank_canvas'): array
    {
        $res = $this->authJson('POST', '/api/v1/stores', [
            'name' => $name, 'currency' => $currency, 'templateId' => $template,
        ])->assertCreated();

        return $res->json('store');
    }
}
