<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Menu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MenuController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'menus' => Menu::with('items')->get()->map(fn ($m) => [
                'id' => $m->id, 'title' => $m->title, 'handle' => $m->handle,
                'items' => $m->items->map(fn ($i) => ['id' => $i->id, 'label' => $i->label, 'target' => $i->target, 'position' => $i->position]),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120']]);
        $menu = Menu::create(['title' => $data['title'], 'handle' => Str::slug($data['title'])]);

        return response()->json(['menu' => ['id' => $menu->id, 'title' => $menu->title, 'handle' => $menu->handle]], 201);
    }

    public function show(string $storeSlug, string $menuId): JsonResponse
    {
        $menu = Menu::with('items')->findOrFail($menuId);

        return response()->json(['menu' => ['id' => $menu->id, 'title' => $menu->title, 'handle' => $menu->handle]]);
    }

    public function destroy(string $storeSlug, string $menuId): JsonResponse
    {
        Menu::findOrFail($menuId)->delete();

        return response()->json(['ok' => true, 'deleted' => $menuId]);
    }

    public function addItem(Request $request, string $storeSlug, string $menuId): JsonResponse
    {
        $menu = Menu::findOrFail($menuId);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'target' => ['required', 'string', 'max:190'],
            'position' => ['sometimes', 'integer', 'min:0'],
        ]);
        $item = $menu->items()->create([
            'label' => $data['label'],
            'target' => $data['target'],
            'position' => $data['position'] ?? $menu->items()->count(),
        ]);

        return response()->json(['menuItem' => ['id' => $item->id, 'label' => $item->label, 'target' => $item->target]], 201);
    }

    public function updateItem(Request $request, string $storeSlug, string $menuId, string $itemId): JsonResponse
    {
        $item = \App\Models\MenuItem::where('menu_id', $menuId)->findOrFail($itemId);
        $data = $request->validate([
            'label' => ['sometimes', 'string', 'max:120'],
            'target' => ['sometimes', 'string', 'max:190'],
            'position' => ['sometimes', 'integer', 'min:0'],
        ]);
        $item->update($data);

        return response()->json(['ok' => true, 'id' => $item->id]);
    }

    public function deleteItem(string $storeSlug, string $menuId, string $itemId): JsonResponse
    {
        \App\Models\MenuItem::where('menu_id', $menuId)->findOrFail($itemId)->delete();

        return response()->json(['ok' => true, 'deleted' => $itemId]);
    }
}
