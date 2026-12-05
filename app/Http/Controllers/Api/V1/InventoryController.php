<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryAdjustment;
use App\Models\InventoryLevel;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    /** Inventory view: per-product totals + health + per-location levels. */
    public function index(Request $request): JsonResponse
    {
        $locationId = $request->query('locationId');
        $health = $request->query('health');
        $search = $request->query('search');

        $products = Product::with('levels')
            ->when($search, fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'LIKE', "%{$s}%")->orWhere('sku', 'LIKE', "%{$s}%")))
            ->get();

        $rows = $products->map(function (Product $p) use ($locationId) {
            $available = $p->totalAvailable();

            return [
                'productId' => $p->id,
                'title' => $p->title,
                'sku' => $p->sku,
                'binName' => $p->bin_name,
                'available' => $locationId && $locationId !== 'all'
                    ? (int) ($p->levels->firstWhere('location_id', $locationId)?->available ?? 0)
                    : $available,
                'committed' => (int) $p->committed,
                'incoming' => (int) $p->incoming,
                'unavailable' => 0,
                'onHand' => $available + (int) $p->committed,
                'stockHealth' => InventoryService::stockHealth($available),
            ];
        });

        if ($health && $health !== 'all') {
            $rows = $rows->where('stockHealth', $health)->values();
        }

        return response()->json([
            'products' => $rows->values(),
            'totalSkus' => $rows->count(),
        ]);
    }

    public function adjust(Request $request): JsonResponse
    {
        $data = $request->validate([
            'productId' => ['required', 'string'],
            'locationId' => ['required', 'string'],
            'delta' => ['required', 'integer', 'min:-100000', 'max:100000'],
            'reason' => ['sometimes', Rule::in(InventoryAdjustment::REASONS)],
        ]);
        $product = Product::findOrFail($data['productId']);
        $newAvailable = InventoryService::adjust($product, $data['locationId'], $data['delta'], $data['reason'] ?? 'Correction');

        return response()->json([
            'ok' => true,
            'productId' => $product->id,
            'newAvailable' => $newAvailable,
            'stockHealth' => InventoryService::stockHealth($newAvailable),
        ]);
    }

    public function transfer(Request $request): JsonResponse
    {
        $data = $request->validate([
            'productId' => ['required', 'string'],
            'fromLocationId' => ['required', 'string'],
            'toLocationId' => ['required', 'string', 'different:fromLocationId'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);
        $product = Product::findOrFail($data['productId']);
        $moved = InventoryService::transfer($product, $data['fromLocationId'], $data['toLocationId'], $data['quantity']);

        return response()->json([
            'ok' => true,
            'moved' => $moved,
            'message' => $moved < $data['quantity']
                ? "Only {$moved} of {$data['quantity']} were available at the source location."
                : "Moved {$moved} units.",
        ]);
    }

    public function adjustments(Request $request): JsonResponse
    {
        $adjustments = InventoryAdjustment::with('product', 'product.levels')
            ->orderBy('created_at', 'desc')
            ->limit((int) $request->query('limit', 100))
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'productId' => $a->product_id,
                'productTitle' => $a->product?->title,
                'locationId' => $a->location_id,
                'delta' => $a->delta,
                'newAvailable' => $a->new_available,
                'reason' => $a->reason,
                'timestamp' => $a->created_at->toISOString(),
            ]);

        return response()->json(['adjustments' => $adjustments]);
    }
}
