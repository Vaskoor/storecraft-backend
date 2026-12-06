<?php

namespace App\Services;

use App\Models\Theme;
use App\Models\ThemeSection;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Theme & visual builder operations — port of the section document
 * mutators in storeLogic.ts (add/duplicate/remove/move/reorder/toggle/
 * update settings/blocks) plus theme publish and package import/export.
 */
class ThemeService
{
    public function publish(Theme $theme): Theme
    {
        return DB::transaction(function () use ($theme) {
            Theme::where('store_id', $theme->store_id)
                ->where('role', 'live')
                ->update(['role' => 'draft']);
            $theme->update(['role' => 'live', 'last_saved_at' => now()]);

            return $theme->refresh();
        });
    }

    public function addSection(Theme $theme, array $data): ThemeSection
    {
        $template = $data['templateId'] ?? 'home';
        $group = in_array($data['group'] ?? 'template', ThemeSection::GROUPS, true) ? ($data['group'] ?? 'template') : 'template';

        $position = (int) ($data['position'] ?? $theme->sections()
            ->where('template_id', $template)
            ->where('group', $group)
            ->max('position') + 1);

        return ThemeSection::create([
            'theme_id' => $theme->id,
            'template_id' => $template,
            'section_id' => $data['sectionId'] ?? ('sec-'.Str::lower(Str::random(8))),
            'type' => $data['sectionType'] ?? 'rich_text',
            'label' => $data['label'] ?? Str::headline($data['sectionType'] ?? 'Section'),
            'group' => $group,
            'position' => $position,
            'visible' => true,
            'locked' => false,
            'settings' => $data['settings'] ?? [],
            'blocks' => $data['blocks'] ?? [],
        ]);
    }

    public function updateSection(Theme $theme, string $sectionId, array $patch): ?ThemeSection
    {
        $section = $theme->sections()->where('section_id', $sectionId)->first();
        if (! $section) {
            return null;
        }
        if (array_key_exists('settings', $patch)) {
            // patch semantics: merge, not replace (mirrors updateSectionSettingsInDocument)
            $section->settings = array_merge($section->settings ?? [], $patch['settings'] ?? []);
        }
        if (array_key_exists('visible', $patch)) {
            $section->visible = (bool) $patch['visible'];
        }
        if (array_key_exists('label', $patch)) {
            $section->label = $patch['label'];
        }
        if (array_key_exists('templateId', $patch) && ! $section->locked) {
            $section->template_id = $patch['templateId'];
        }
        if (array_key_exists('blocks', $patch)) {
            $section->blocks = $patch['blocks'];
        }
        $section->save();

        return $section;
    }

    public function duplicateSection(Theme $theme, string $sectionId): ?ThemeSection
    {
        $section = $theme->sections()->where('section_id', $sectionId)->first();
        if (! $section) {
            return null;
        }
        $copy = $section->replicate();
        $copy->section_id = 'sec-'.Str::lower(Str::random(8));
        $copy->label = ($section->label ? $section->label.' ' : '').'Copy';
        $copy->locked = false;
        $copy->position = $section->position + 1;
        $copy->save();
        $this->renumber($theme, $section->template_id, $section->group);

        return $copy;
    }

    public function moveSection(Theme $theme, string $sectionId, int $delta): ?ThemeSection
    {
        $section = $theme->sections()->where('section_id', $sectionId)->first();
        if (! $section || $section->locked) {
            return null;
        }
        $target = $section->position + $delta;
        $section->update(['position' => max(0, $target)]);
        $this->renumber($theme, $section->template_id, $section->group);

        return $section->refresh();
    }

    public function reorderSection(Theme $theme, string $sectionId, int $position): ?ThemeSection
    {
        $section = $theme->sections()->where('section_id', $sectionId)->first();
        if (! $section || $section->locked) {
            return null;
        }
        $section->update(['position' => max(0, $position)]);
        $this->renumber($theme, $section->template_id, $section->group);

        return $section->refresh();
    }

    public function removeSection(Theme $theme, string $sectionId): bool
    {
        $section = $theme->sections()->where('section_id', $sectionId)->first();
        if (! $section || $section->locked) {
            return false;
        }
        $template = $section->template_id;
        $group = $section->group;
        $section->delete();
        $this->renumber($theme, $template, $group);

        return true;
    }

    public function toggleVisibility(Theme $theme, string $sectionId, bool $visible): ?ThemeSection
    {
        $section = $theme->sections()->where('section_id', $sectionId)->first();
        if (! $section) {
            return null;
        }
        $section->update(['visible' => $visible]);

        return $section;
    }

    public function addBlock(Theme $theme, string $sectionId, array $block): ?array
    {
        $section = $theme->sections()->where('section_id', $sectionId)->first();
        if (! $section) {
            return null;
        }
        $blocks = $section->blocks ?? [];
        $block['id'] = $block['id'] ?? ('blk-'.Str::lower(Str::random(8)));
        $block['visible'] = $block['visible'] ?? true;
        $block['settings'] = $block['settings'] ?? [];
        $blocks[] = $block;
        $section->update(['blocks' => $blocks]);

        return $block;
    }

    public function updateBlock(Theme $theme, string $sectionId, string $blockId, array $patch): ?array
    {
        $section = $theme->sections()->where('section_id', $sectionId)->first();
        if (! $section) {
            return null;
        }
        $blocks = $section->blocks ?? [];
        foreach ($blocks as $i => $b) {
            if (($b['id'] ?? '') === $blockId) {
                $blocks[$i] = array_merge($b, $patch);
                if (isset($patch['settings'])) {
                    $blocks[$i]['settings'] = array_merge($b['settings'] ?? [], $patch['settings']);
                }
                $section->update(['blocks' => $blocks]);

                return $blocks[$i];
            }
        }

        return null;
    }

    public function removeBlock(Theme $theme, string $sectionId, string $blockId): bool
    {
        $section = $theme->sections()->where('section_id', $sectionId)->first();
        if (! $section) {
            return false;
        }
        $blocks = array_values(array_filter($section->blocks ?? [], fn ($b) => ($b['id'] ?? '') !== $blockId));
        if (count($blocks) === count($section->blocks ?? [])) {
            return false;
        }
        $section->update(['blocks' => $blocks]);

        return true;
    }

    public function updateAppEmbed(Theme $theme, string $embedId, array $patch): ?array
    {
        $embeds = $theme->app_embeds ?? [];
        foreach ($embeds as $i => $e) {
            if (($e['id'] ?? '') === $embedId) {
                if (isset($patch['enabled'])) {
                    $embeds[$i]['enabled'] = (bool) $patch['enabled'];
                }
                if (isset($patch['settings'])) {
                    $embeds[$i]['settings'] = array_merge($e['settings'] ?? [], $patch['settings']);
                }
                $theme->update(['app_embeds' => $embeds]);

                return $embeds[$i];
            }
        }

        return null;
    }

    /** Import a CustomThemePackageV1 (schemaVersion storecraft-theme-v1). */
    public function importPackage(Store $store, array $package): Theme
    {
        if (($package['schemaVersion'] ?? '') !== 'storecraft-theme-v1') {
            abort(422, 'Unsupported theme package schema — expected "storecraft-theme-v1".');
        }

        return DB::transaction(function () use ($store, $package) {
            $theme = Theme::create([
                'name' => $package['name'] ?? 'Imported Theme',
                'category' => $package['category'] ?? null,
                'author' => $package['author'] ?? null,
                'version' => $package['version'] ?? '1.0.0',
                'is_custom' => true,
                'role' => 'draft',
                'description' => $package['description'] ?? null,
                'settings' => array_merge([
                    'bgColor' => '#ffffff', 'surfaceColor' => '#f6f6f6', 'accentColor' => '#111111',
                    'textColor' => '#121212',
                ], $package['settings'] ?? []),
                'app_embeds' => [],
                'last_saved_at' => now(),
            ]);

            foreach ($package['sectionsByTemplate'] ?? [] as $templateId => $sections) {
                foreach (array_values($sections) as $i => $sec) {
                    $this->addSection($theme, [
                        'templateId' => $templateId,
                        'sectionId' => 'imp-'.Str::lower(Str::random(8)),
                        'sectionType' => $sec['type'] ?? 'rich_text',
                        'label' => $sec['label'] ?? null,
                        'group' => $sec['group'] ?? 'template',
                        'position' => $sec['position'] ?? $i,
                        'settings' => $sec['settings'] ?? [],
                        'blocks' => $sec['blocks'] ?? [],
                    ]);
                }
            }

            return $theme;
        });
    }

    /** Export the storecraft-theme-v1 package for a theme. */
    public function exportPackage(Theme $theme): array
    {
        $sectionsByTemplate = [];
        foreach ($theme->sections as $sec) {
            $sectionsByTemplate[$sec->template_id][] = [
                'id' => $sec->section_id,
                'type' => $sec->type,
                'label' => $sec->label,
                'group' => $sec->group,
                'visible' => (bool) $sec->visible,
                'position' => $sec->position,
                'settings' => $sec->settings ?? [],
                'blocks' => $sec->blocks ?? [],
            ];
        }

        return [
            'schemaVersion' => 'storecraft-theme-v1',
            'name' => $theme->name,
            'author' => $theme->author,
            'version' => $theme->version,
            'category' => $theme->category,
            'description' => $theme->description,
            'settings' => $theme->settings,
            'sectionsByTemplate' => $sectionsByTemplate,
        ];
    }

    private function renumber(Theme $theme, string $templateId, string $group): void
    {
        $sections = $theme->sections()
            ->where('template_id', $templateId)
            ->where('group', $group)
            ->orderBy('position')
            ->get();
        foreach ($sections->values() as $i => $s) {
            if ($s->position !== $i) {
                $s->update(['position' => $i]);
            }
        }
    }
}
