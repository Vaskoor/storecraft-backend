<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AgentRun;
use App\Services\ActionEngine;
use App\Services\AgentService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AgentController extends Controller
{
    public function __construct(private AgentService $agent, private ActionEngine $engine) {}

    /**
     * Same contract as the original Express /api/agent: prompt + optional
     * history/storeSnapshot/currentRoute → { reply, actions } (hydrated).
     * Every run is persisted for audit. Without GEMINI_API_KEY the service
     * answers in deterministic mock mode.
     */
    public function ask(Request $request): JsonResponse
    {
        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:4000'],
            'history' => ['sometimes', 'array', 'max:20'],
            'history.*.role' => ['required_with:history', 'in:user,sidekick'],
            'history.*.text' => ['required_with:history', 'string', 'max:4000'],
            'storeSnapshot' => ['sometimes', 'nullable', 'string', 'max:200000'],
            'currentRoute' => ['sometimes', 'nullable', 'string', 'max:60'],
        ]);

        $run = $this->agent->ask(
            TenantContext::store(),
            Auth::user(),
            $data['prompt'],
            $data['history'] ?? [],
            $data['storeSnapshot'] ?? null,
            $data['currentRoute'] ?? null
        );

        $status = $run->status;
        $http = $status === 'failed' ? 502 : 200;

        return response()->json([
            'reply' => $run->reply ?? ($run->error ?? 'Agent run failed.'),
            'actions' => $run->actions ?? [],
            'runId' => $run->id,
            'status' => $status,
            'mock' => $status === 'mocked',
        ], $http);
    }

    /** Execute an ordered list of action objects server-side (persisted state changes). */
    public function apply(Request $request): JsonResponse
    {
        $data = $request->validate([
            'actions' => ['required', 'array', 'max:50'],
        ]);

        $outcome = $this->engine->apply(TenantContext::store(), $data['actions']);

        return response()->json([
            'ok' => collect($outcome['results'])->every(fn ($r) => $r['ok']),
            'results' => $outcome['results'],
            'suggestedRoute' => $outcome['suggestedRoute'],
        ]);
    }

    public function runs(Request $request): JsonResponse
    {
        return response()->json([
            'runs' => AgentRun::orderBy('created_at', 'desc')
                ->limit((int) $request->query('limit', 20))
                ->get()->map(fn ($r) => [
                    'id' => $r->id, 'prompt' => $r->prompt, 'reply' => $r->reply,
                    'actions' => $r->actions, 'status' => $r->status,
                    'error' => $r->error, 'createdAt' => $r->created_at->toISOString(),
                ]),
        ]);
    }
}
