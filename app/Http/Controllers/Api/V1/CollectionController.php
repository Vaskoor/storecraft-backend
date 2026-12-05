<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CollectionController extends Controller
{
    public function index(): JsonResponse
    {
        $collections = Collection::with('products')->get();

        return response()->json([
            'collections' => $collections->map(fn ($c) => [
                'id' => $c->id, 'title' => $c->title, 'handle' => $c->handle,
                'description' => $c->description, 'image' => $c->image,
                'productIds' => $c->products->pluck('id'),
                'productCount' => $c->products->count(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'string', 'max:500'],
            'seoTitle' => ['nullable', 'string', 'max:190'],
            'seoDescription' => ['nullable', 'string', 'max:500'],
        ]);
        $collection = Collection::create([
            ...collect($data)->only(['title', 'description', 'image', 'seo_title', 'seo_description'])
                ->mapWithKeys(fn ($v, $k) => [collect(['seoTitle' => 'seo_title', 'seoDescription' => 'seo_description'])[$k] ?? $k => $v])->all(),
            'handle' => Str::slug($data['title']).'-'.Str::lower(Str::random(5)),
        ]);

        return response()->json(['collection' => ['id' => $collection->id, 'title' => $collection->title, 'handle' => $collection->handle]], 201);
    }

    public function show(string $storeSlug, string $collectionId): JsonResponse
    {
        $collection = Collection::with('products')->findOrFail($collectionId);

        return response()->json([
            'collection' => [
                'id' => $collection->id, 'title' => $collection->title, 'handle' => $collection->handle,
                'description' => $collection->description, 'image' => $collection->image,
                'products' => $collection->products->map(fn ($p) => $p->toCatalogArray()),
            ],
        ]);
    }

    public function update(Request $request, string $storeSlug, string $collectionId): JsonResponse
    {
        $collection = Collection::findOrFail($collectionId);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:190'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'string', 'max:500'],
            'seoTitle' => ['nullable', 'string', 'max:190'],
            'seoDescription' => ['nullable', 'string', 'max:500'],
        ]);
        $collection->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['seoTitle' => 'seo_title', 'seoDescription' => 'seo_description'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'id' => $collection->id]);
    }

    public function destroy(string $storeSlug, string $collectionId): JsonResponse
    {
        Collection::findOrFail($collectionId)->delete();

        return response()->json(['ok' => true, 'deleted' => $collectionId]);
    }

    public function attach(Request $request, string $storeSlug, string $collectionId): JsonResponse
    {
        $data = $request->validate(['productIds' => ['required', 'array', 'min:1']]);
        $collection = Collection::findOrFail($collectionId);
        $collection->products()->syncWithoutDetaching($data['productIds']);

        return response()->json(['ok' => true, 'productCount' => $collection->products()->count()]);
    }

    public function detach(string $storeSlug, string $collectionId, string $productId): JsonResponse
    {
        $collection = Collection::findOrFail($collectionId);
        $collection->products()->detach($productId);

        return response()->json(['ok' => true, 'productCount' => $collection->products()->count()]);
    }
}
