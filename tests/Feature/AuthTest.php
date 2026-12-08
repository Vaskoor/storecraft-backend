<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\RunsApi;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase, RunsApi;

    public function test_register_login_me_logout_flow(): void
    {
        $email = 'flow-'.uniqid().'@storecraft.test';

        $reg = $this->postJson('/api/v1/auth/register', [
            'name' => 'Flow User', 'email' => $email, 'password' => 'super-secret-1',
        ]);
        $reg->assertCreated()->assertJsonStructure(['user' => ['id', 'name', 'email'], 'token']);

        $login = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'super-secret-1']);
        $login->assertOk()->assertJsonStructure(['token']);
        $token = $login->json('token');

        $me = $this->json('GET', '/api/v1/auth/me', [], ['Authorization' => "Bearer {$token}"]);
        $me->assertOk()->assertJsonPath('user.email', $email);

        $bad = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'wrong-password']);
        $bad->assertStatus(422);

        $out = $this->json('POST', '/api/v1/auth/logout', [], ['Authorization' => "Bearer {$token}"]);
        $out->assertOk();

        // RequestGuards cache per process in tests — flush to re-validate the revoked token
        $this->app->make('auth')->forgetGuards();

        $after = $this->json('GET', '/api/v1/auth/me', [], ['Authorization' => "Bearer {$token}"]);
        $after->assertStatus(401);
    }

    public function test_protected_routes_require_token(): void
    {
        $this->getJson('/api/v1/stores')->assertStatus(401);
        $this->getJson('/api/v1/stores/x/products')->assertStatus(401);
    }
}
