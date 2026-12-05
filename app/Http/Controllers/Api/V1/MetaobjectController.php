<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Metaobject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MetaobjectController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'metaobjects' => Metaobject::all()->map(fn ($m) => [
                'id' => $m->id, 'definitionType' => $m->definition_type,
                'handle' => $m->handle, 'displayName' => $m->display_name,
                'fields' => $m->fields, 'status' => $m->status,
                'updatedAt' => $m->updated_at->toISOString(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'definitionType' => ['required', 'string', 'max:120'],
            'displayName' => ['required', 'string', 'max:190'],
            'fields' => ['sometimes', 'array'],
            'status' => ['sometimes', 'in:active,draft'],
        ]);
        $mo = Metaobject::create([
            'definition_type' => $data['definitionType'],
            'handle' => Str::slug($data['displayName']).'-'.Str::lower(Str::random(5)),
            'display_name' => $data['displayName'],
            'fields' => $data['fields'] ?? [],
            'status' => $data['status'] ?? 'active',
        ]);

        return response()->json(['metaobject' => ['id' => $mo->id, 'displayName' => $mo->display_name]], 201);
    }

    public function update(Request $request, string $storeSlug, string $metaobjectId): JsonResponse
    {
        $mo = Metaobject::findOrFail($metaobjectId);
        $data = $request->validate([
            'displayName' => ['sometimes', 'string', 'max:190'],
            'fields' => ['sometimes', 'array'],
            'status' => ['sometimes', 'in:active,draft'],
        ]);
        $mo->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['displayName' => 'display_name', 'definitionType' => 'definition_type'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'id' => $mo->id]);
    }

    public function destroy(string $storeSlug, string $metaobjectId): JsonResponse
    {
        Metaobject::findOrFail($metaobjectId)->delete();

        return response()->json(['ok' => true, 'deleted' => $metaobjectId]);
    }
}
