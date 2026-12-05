<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventorySavedView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryViewController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'savedViews' => InventorySavedView::all()->map(fn ($v) => [
                'id' => $v->id, 'name' => $v->name, 'locationId' => $v->location_id,
                'healthFilter' => $v->health_filter, 'search' => $v->search,
                'columns' => $v->columns, 'locked' => (bool) $v->locked,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'locationId' => ['nullable', 'string'],
            'healthFilter' => ['sometimes', Rule::in(['all', 'in_stock', 'low_stock', 'out_of_stock'])],
            'search' => ['nullable', 'string', 'max:190'],
            'columns' => ['nullable', 'array'],
            'locked' => ['sometimes', 'boolean'],
        ]);
        $view = InventorySavedView::create(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['healthFilter' => 'health_filter', 'locationId' => 'location_id'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['savedView' => ['id' => $view->id, 'name' => $view->name]], 201);
    }

    public function update(Request $request, string $storeSlug, string $inventoryViewId): JsonResponse
    {
        $view = InventorySavedView::findOrFail($inventoryViewId);
        if ($view->locked) {
            return response()->json(['error' => 'This saved view is locked.'], 403);
        }
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'locationId' => ['nullable', 'string'],
            'healthFilter' => ['sometimes', Rule::in(['all', 'in_stock', 'low_stock', 'out_of_stock'])],
            'search' => ['nullable', 'string', 'max:190'],
            'columns' => ['nullable', 'array'],
        ]);
        $view->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['healthFilter' => 'health_filter', 'locationId' => 'location_id'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'id' => $view->id]);
    }

    public function destroy(string $storeSlug, string $inventoryViewId): JsonResponse
    {
        $view = InventorySavedView::findOrFail($inventoryViewId);
        if ($view->locked) {
            return response()->json(['error' => 'This saved view is locked.'], 403);
        }
        $view->delete();

        return response()->json(['ok' => true, 'deleted' => $inventoryViewId]);
    }
}
