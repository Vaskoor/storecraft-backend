<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PurchaseOrderController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'purchaseOrders' => PurchaseOrder::with('items')->orderBy('created_at', 'desc')->get()->map(fn ($po) => [
                'id' => $po->id, 'poNumber' => $po->po_number, 'supplier' => $po->supplier,
                'destinationLocationId' => $po->destination_location_id, 'status' => $po->status,
                'expectedDate' => $po->expected_date?->toDateString(), 'notes' => $po->notes,
                'items' => $po->items->map(fn ($i) => [
                    'productId' => $i->product_id, 'title' => $i->title, 'sku' => $i->sku,
                    'orderedQty' => $i->ordered_qty, 'receivedQty' => $i->received_qty,
                    'costPerUnit' => (float) $i->cost_per_unit,
                ]),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'supplier' => ['required', 'string', 'max:190'],
            'destinationLocationId' => ['required', 'string'],
            'expectedDate' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['required', 'string'],
            'items.*.title' => ['required', 'string', 'max:190'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.orderedQty' => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.costPerUnit' => ['required', 'numeric', 'min:0'],
        ]);

        $po = PurchaseOrder::create([
            'po_number' => 'PO-'.strtoupper(Str::random(6)),
            'supplier' => $data['supplier'],
            'destination_location_id' => $data['destinationLocationId'],
            'expected_date' => $data['expectedDate'] ?? null,
            'notes' => $data['notes'] ?? null,
            'status' => 'ordered',
        ]);
        foreach ($data['items'] as $item) {
            $po->items()->create(collect($item)->mapWithKeys(fn ($v, $k) => [
                ['productId' => 'product_id', 'orderedQty' => 'ordered_qty', 'costPerUnit' => 'cost_per_unit', 'title' => 'title', 'sku' => 'sku'][$k] => $v,
            ])->all());
        }

        return response()->json(['purchaseOrder' => ['id' => $po->id, 'poNumber' => $po->po_number, 'status' => $po->status]], 201);
    }

    public function show(string $storeSlug, string $purchaseOrderId): JsonResponse
    {
        $po = PurchaseOrder::with('items')->findOrFail($purchaseOrderId);

        return response()->json(['purchaseOrder' => ['id' => $po->id, 'poNumber' => $po->po_number, 'status' => $po->status, 'supplier' => $po->supplier]]);
    }

    /** Receive remaining quantities into the destination location (idempotent when received). */
    public function receive(string $storeSlug, string $purchaseOrderId): JsonResponse
    {
        $po = PurchaseOrder::with('items')->findOrFail($purchaseOrderId);
        $wasReceived = $po->status === 'received';
        $po = InventoryService::receivePurchaseOrder($po);

        return response()->json([
            'ok' => true,
            'status' => $po->status,
            'idempotent' => $wasReceived,
            'message' => $wasReceived ? 'Purchase order was already fully received.' : 'Remaining quantities received into destination location.',
        ]);
    }
}
