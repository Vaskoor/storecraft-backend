<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StorePage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PageController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'pages' => StorePage::all()->map(fn ($p) => [
                'id' => $p->id, 'title' => $p->title, 'handle' => $p->handle,
                'template' => $p->template, 'published' => (bool) $p->published,
                'seoTitle' => $p->seo_title, 'seoDescription' => $p->seo_description,
                'summary' => $p->summary, 'updatedAt' => $p->updated_at->toISOString(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'template' => ['sometimes', Rule::in(['home', 'product', 'collection', 'contact'])],
            'summary' => ['nullable', 'string', 'max:2000'],
            'published' => ['sometimes', 'boolean'],
        ]);
        $page = StorePage::create([
            'title' => $data['title'],
            'handle' => Str::slug($data['title']).'-'.Str::lower(Str::random(5)),
            'template' => $data['template'] ?? 'contact',
            'summary' => $data['summary'] ?? null,
            'published' => $data['published'] ?? true,
        ]);

        return response()->json(['page' => ['id' => $page->id, 'title' => $page->title, 'handle' => $page->handle]], 201);
    }

    public function update(Request $request, string $storeSlug, string $pageId): JsonResponse
    {
        $page = StorePage::findOrFail($pageId);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:190'],
            'template' => ['sometimes', Rule::in(['home', 'product', 'collection', 'contact'])],
            'summary' => ['nullable', 'string', 'max:2000'],
            'published' => ['sometimes', 'boolean'],
            'seoTitle' => ['nullable', 'string', 'max:190'],
            'seoDescription' => ['nullable', 'string', 'max:500'],
        ]);
        $page->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['seoTitle' => 'seo_title', 'seoDescription' => 'seo_description'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'id' => $page->id]);
    }

    public function destroy(string $storeSlug, string $pageId): JsonResponse
    {
        StorePage::findOrFail($pageId)->delete();

        return response()->json(['ok' => true, 'deleted' => $pageId]);
    }
}
