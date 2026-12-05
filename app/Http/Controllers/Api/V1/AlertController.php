<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'alerts' => Alert::orderBy('created_at', 'desc')->get()->map(fn ($a) => [
                'id' => $a->id, 'title' => $a->title, 'description' => $a->description,
                'time' => $a->time, 'read' => (bool) $a->read, 'route' => $a->route,
            ]),
        ]);
    }

    public function markRead(string $storeSlug, string $alertId): JsonResponse
    {
        $alert = Alert::findOrFail($alertId);
        $alert->update(['read' => true]);

        return response()->json(['ok' => true, 'id' => $alert->id]);
    }
}
