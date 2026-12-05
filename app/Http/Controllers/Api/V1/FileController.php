<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MediaFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FileController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'files' => MediaFile::orderBy('created_at', 'desc')->get()->map(fn ($f) => [
                'id' => $f->id, 'name' => $f->name, 'url' => $f->url, 'mimeType' => $f->mime_type,
                'sizeKb' => $f->size_kb, 'width' => $f->width, 'height' => $f->height,
                'altText' => $f->alt_text, 'source' => $f->source, 'uploadedAt' => $f->created_at->toISOString(),
            ]),
        ]);
    }

    /** Registers a media asset (upload handled by object storage in production). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'url' => ['required', 'string', 'max:1000'],
            'mimeType' => ['nullable', 'string', 'max:120'],
            'sizeKb' => ['sometimes', 'integer', 'min:0'],
            'width' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'height' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'altText' => ['nullable', 'string', 'max:500'],
            'source' => ['sometimes', Rule::in(['seed', 'upload', 'url'])],
        ]);
        $file = MediaFile::create(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['mimeType' => 'mime_type', 'sizeKb' => 'size_kb', 'altText' => 'alt_text'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['file' => ['id' => $file->id, 'name' => $file->name, 'url' => $file->url]], 201);
    }

    public function show(string $storeSlug, string $fileId): JsonResponse
    {
        $f = MediaFile::findOrFail($fileId);

        return response()->json(['file' => ['id' => $f->id, 'name' => $f->name, 'url' => $f->url]]);
    }

    public function destroy(string $storeSlug, string $fileId): JsonResponse
    {
        MediaFile::findOrFail($fileId)->delete();

        return response()->json(['ok' => true, 'deleted' => $fileId]);
    }
}
