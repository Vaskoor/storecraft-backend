<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'locations' => Location::all()->map(fn ($l) => [
                'id' => $l->id, 'name' => $l->name, 'city' => $l->city, 'isDefault' => (bool) $l->is_default,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'isDefault' => ['sometimes', 'boolean'],
        ]);
        if ($data['isDefault'] ?? false) {
            Location::query()->update(['is_default' => false]);
        }
        $location = Location::create([
            'name' => $data['name'], 'city' => $data['city'],
            'is_default' => (bool) ($data['isDefault'] ?? false),
        ]);

        return response()->json(['location' => ['id' => $location->id, 'name' => $location->name, 'city' => $location->city, 'isDefault' => (bool) $location->is_default]], 201);
    }
}
