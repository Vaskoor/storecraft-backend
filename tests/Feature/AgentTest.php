<?php

namespace Tests\Feature;

use App\Models\AgentRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\RunsApi;
use Tests\TestCase;

/**
 * Agent endpoint: without GEMINI_API_KEY the deterministic MOCK mode must
 * still produce valid actions that the /agent/apply pipeline executes —
 * and every run is persisted for audit.
 */
class AgentTest extends TestCase
{
    use RefreshDatabase, RunsApi;

    public function test_mock_agent_run_and_apply_pipeline(): void
    {
        $this->setUpApi();
        $store = $this->provisionStore('Agent Store', 'USD', 'studio_decor');

        $run = $this->authJson('POST', "/api/v1/stores/{$store['slug']}/agent", [
            'prompt' => 'Create a discount and add a dark theme',
            'currentRoute' => 'home',
        ], $store['slug'])->assertOk();

        $this->assertTrue($run->json('mock'));
        $actions = $run->json('actions');
        $this->assertNotEmpty($actions);

        // apply the actions the mock produced
        $applied = $this->authJson('POST', "/api/v1/stores/{$store['slug']}/agent/apply", [
            'actions' => $actions,
        ], $store['slug'])->assertOk();
        $this->assertTrue($applied->json('ok'));

        $discounts = $this->authJson('GET', "/api/v1/stores/{$store['slug']}/discounts", store: $store['slug'])->json('discounts');
        $this->assertNotNull(collect($discounts)->firstWhere('code', 'SIDEKICK10'));

        // audit trail persisted
        $runs = $this->authJson('GET', "/api/v1/stores/{$store['slug']}/agent/runs", store: $store['slug'])->assertOk()->json('runs');
        $this->assertSame(1, count($runs));
        $this->assertNotNull(AgentRun::find($runs[0]['id']));
    }

    public function test_agent_requires_prompt(): void
    {
        $this->setUpApi();
        $store = $this->provisionStore('Agent Store 2', 'USD', 'blank_canvas');
        $this->authJson('POST', "/api/v1/stores/{$store['slug']}/agent", [], $store['slug'])->assertStatus(422);
    }
}
