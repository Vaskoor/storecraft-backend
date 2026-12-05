<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class BlogPostController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'blogPosts' => BlogPost::orderBy('created_at', 'desc')->get()->map(fn ($b) => [
                'id' => $b->id, 'title' => $b->title, 'handle' => $b->handle,
                'author' => $b->author, 'category' => $b->category, 'excerpt' => $b->excerpt,
                'published' => (bool) $b->published, 'publishedAt' => $b->published_at?->toISOString(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'category' => ['nullable', 'string', 'max:120'],
            'excerpt' => ['nullable', 'string', 'max:2000'],
            'published' => ['sometimes', 'boolean'],
        ]);
        $post = BlogPost::create([
            'title' => $data['title'],
            'handle' => Str::slug($data['title']).'-'.Str::lower(Str::random(5)),
            'author' => $request->user()->name,
            'category' => $data['category'] ?? 'News',
            'excerpt' => $data['excerpt'] ?? null,
            'published' => $data['published'] ?? true,
            'published_at' => ($data['published'] ?? true) ? now() : null,
        ]);

        return response()->json(['blogPost' => ['id' => $post->id, 'title' => $post->title, 'handle' => $post->handle]], 201);
    }

    public function update(Request $request, string $storeSlug, string $blogPostId): JsonResponse
    {
        $post = BlogPost::findOrFail($blogPostId);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:190'],
            'category' => ['nullable', 'string', 'max:120'],
            'excerpt' => ['nullable', 'string', 'max:2000'],
            'published' => ['sometimes', 'boolean'],
        ]);
        $post->update(collect($data)->all());
        if (isset($data['published'])) {
            $post->update(['published_at' => $data['published'] ? now() : null]);
        }

        return response()->json(['ok' => true, 'id' => $post->id]);
    }

    public function destroy(string $storeSlug, string $blogPostId): JsonResponse
    {
        BlogPost::findOrFail($blogPostId)->delete();

        return response()->json(['ok' => true, 'deleted' => $blogPostId]);
    }
}
