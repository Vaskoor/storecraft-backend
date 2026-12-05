<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Theme;
use App\Services\ThemeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ThemeController extends Controller
{
    public function __construct(private ThemeService $themes) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'themes' => \App\Support\TenantContext::store()->themes->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'role' => $t->role, 'category' => $t->category,
                'author' => $t->author, 'version' => $t->version, 'isCustom' => (bool) $t->is_custom,
                'description' => $t->description, 'settings' => $t->settings,
                'lastSaved' => $t->last_saved_at?->toISOString(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'settings' => ['nullable', 'array'],
        ]);
        $theme = \App\Support\TenantContext::store()->themes()->create([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'role' => 'draft',
            'is_custom' => true,
            'settings' => array_merge(
                \App\Support\TenantContext::store()->themes()->where('role', 'live')->first()?->settings ?? [],
                $data['settings'] ?? []
            ),
            'app_embeds' => [],
            'last_saved_at' => now(),
        ]);

        return response()->json(['theme' => ['id' => $theme->id, 'name' => $theme->name, 'role' => $theme->role]], 201);
    }

    public function show(string $storeSlug, string $themeId): JsonResponse
    {
        $theme = Theme::with('sections')->findOrFail($themeId);

        return response()->json(['theme' => [
            'id' => $theme->id, 'name' => $theme->name, 'role' => $theme->role,
            'settings' => $theme->settings, 'appEmbeds' => $theme->app_embeds,
            'sections' => $theme->sections->map(fn ($s) => [
                'id' => $s->section_id, 'type' => $s->type, 'label' => $s->label,
                'templateId' => $s->template_id, 'group' => $s->group,
                'position' => $s->position, 'visible' => (bool) $s->visible,
                'locked' => (bool) $s->locked, 'settings' => $s->settings, 'blocks' => $s->blocks,
            ]),
        ]]);
    }

    public function update(Request $request, string $storeSlug, string $themeId): JsonResponse
    {
        $theme = Theme::findOrFail($themeId);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'settings' => ['sometimes', 'array'],
        ]);
        if (isset($data['settings'])) {
            // patch-merge, mirroring update_theme_settings
            $data['settings'] = array_merge($theme->settings ?? [], $data['settings']);
        }
        $theme->update($data);
        $theme->update(['last_saved_at' => now()]);

        return response()->json(['ok' => true, 'settings' => $theme->refresh()->settings]);
    }

    /** Publish: current live → draft, this theme → live (single live theme invariant). */
    public function publish(string $storeSlug, string $themeId): JsonResponse
    {
        $theme = Theme::findOrFail($themeId);
        $theme = $this->themes->publish($theme);

        return response()->json(['ok' => true, 'themeId' => $theme->id, 'role' => $theme->role]);
    }

    public function import(Request $request): JsonResponse
    {
        $data = $request->validate(['package' => ['required', 'array']]);
        $theme = $this->themes->importPackage(\App\Support\TenantContext::store(), $data['package']);

        return response()->json(['theme' => ['id' => $theme->id, 'name' => $theme->name]], 201);
    }

    public function export(string $storeSlug, string $themeId): JsonResponse
    {
        $theme = Theme::with('sections')->findOrFail($themeId);

        return response()->json(['package' => $this->themes->exportPackage($theme)]);
    }

    public function addSection(Request $request, string $storeSlug, string $themeId): JsonResponse
    {
        $theme = Theme::findOrFail($themeId);
        $data = $request->validate([
            'templateId' => ['sometimes', 'in:home,product,collection,contact'],
            'sectionType' => ['required', 'string', 'max:60'],
            'group' => ['sometimes', 'in:header,template,footer'],
            'settings' => ['sometimes', 'array'],
            'blocks' => ['sometimes', 'array'],
            'position' => ['sometimes', 'integer', 'min:0'],
        ]);
        $section = $this->themes->addSection($theme, $data);

        return response()->json(['section' => ['id' => $section->section_id, 'type' => $section->type, 'position' => $section->position]], 201);
    }

    public function updateSection(Request $request, string $storeSlug, string $themeId, string $sectionId): JsonResponse
    {
        $theme = Theme::findOrFail($themeId);
        $data = $request->validate([
            'settings' => ['sometimes', 'array'],
            'visible' => ['sometimes', 'boolean'],
            'label' => ['sometimes', 'string', 'max:190'],
            'blocks' => ['sometimes', 'array'],
        ]);
        $section = $this->themes->updateSection($theme, $sectionId, $data);
        if (! $section) {
            return response()->json(['error' => 'Section not found.'], 404);
        }

        return response()->json(['section' => ['id' => $section->section_id, 'settings' => $section->settings, 'visible' => (bool) $section->visible]]);
    }

    public function duplicateSection(string $storeSlug, string $themeId, string $sectionId): JsonResponse
    {
        $section = $this->themes->duplicateSection(Theme::findOrFail($themeId), $sectionId);
        if (! $section) {
            return response()->json(['error' => 'Section not found.'], 404);
        }

        return response()->json(['section' => ['id' => $section->section_id, 'label' => $section->label]], 201);
    }

    public function moveSection(Request $request, string $storeSlug, string $themeId, string $sectionId): JsonResponse
    {
        $theme = Theme::findOrFail($themeId);
        $data = $request->validate([
            'delta' => ['sometimes', 'integer'],
            'position' => ['sometimes', 'integer', 'min:0'],
        ]);
        $section = isset($data['position'])
            ? $this->themes->reorderSection($theme, $sectionId, $data['position'])
            : $this->themes->moveSection($theme, $sectionId, $data['delta'] ?? 1);
        if (! $section) {
            return response()->json(['error' => 'Section not found or locked.'], 404);
        }

        return response()->json(['section' => ['id' => $section->section_id, 'position' => $section->position]]);
    }

    public function removeSection(string $storeSlug, string $themeId, string $sectionId): JsonResponse
    {
        if (! $this->themes->removeSection(Theme::findOrFail($themeId), $sectionId)) {
            return response()->json(['error' => 'Section not found or locked.'], 404);
        }

        return response()->json(['ok' => true, 'deleted' => $sectionId]);
    }

    public function addBlock(Request $request, string $storeSlug, string $themeId, string $sectionId): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'max:60'],
            'label' => ['sometimes', 'nullable', 'string', 'max:190'],
            'settings' => ['sometimes', 'array'],
        ]);
        $block = $this->themes->addBlock(Theme::findOrFail($themeId), $sectionId, $data);
        if (! $block) {
            return response()->json(['error' => 'Section not found.'], 404);
        }

        return response()->json(['block' => $block], 201);
    }

    public function updateBlock(Request $request, string $storeSlug, string $themeId, string $sectionId, string $blockId): JsonResponse
    {
        $data = $request->validate([
            'label' => ['sometimes', 'nullable', 'string', 'max:190'],
            'visible' => ['sometimes', 'boolean'],
            'settings' => ['sometimes', 'array'],
        ]);
        $block = $this->themes->updateBlock(Theme::findOrFail($themeId), $sectionId, $blockId, $data);
        if (! $block) {
            return response()->json(['error' => 'Block not found.'], 404);
        }

        return response()->json(['block' => $block]);
    }

    public function removeBlock(string $storeSlug, string $themeId, string $sectionId, string $blockId): JsonResponse
    {
        if (! $this->themes->removeBlock(Theme::findOrFail($themeId), $sectionId, $blockId)) {
            return response()->json(['error' => 'Block not found.'], 404);
        }

        return response()->json(['ok' => true, 'deleted' => $blockId]);
    }

    public function updateAppEmbed(Request $request, string $storeSlug, string $themeId, string $embedId): JsonResponse
    {
        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'settings' => ['sometimes', 'array'],
        ]);
        $embed = $this->themes->updateAppEmbed(Theme::findOrFail($themeId), $embedId, $data);
        if (! $embed) {
            return response()->json(['error' => 'App embed not found.'], 404);
        }

        return response()->json(['appEmbed' => $embed]);
    }
}
