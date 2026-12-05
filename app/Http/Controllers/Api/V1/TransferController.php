<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\StockTransfer;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TransferController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'transfers' => StockTransfer::with('items')->orderBy('created_at', 'desc')->get()->map(fn ($t) => [
                'id' => $t->id, 'transferNumber' => $t->transfer_number,
                'originLocationId' => $t->origin_location_id,
                'destinationLocationId' => $t->destination_location_id,
                'status' => $t->status,
                'items' => $t->items->map(fn ($i) => [
                    'productId' => $i->product_id, 'title' => $i->title, 'sku' => $i->sku, 'quantity' => $i->quantity,
                ]),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'originLocationId' => ['required', 'string', 'different:destinationLocationId'],
            'destinationLocationId' => ['required', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.productId' => ['required', 'string'],
            'items.*.title' => ['required', 'string', 'max:190'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $transfer = StockTransfer::create([
            'transfer_number' => 'TR-'.strtoupper(Str::random(6)),
            'origin_location_id' => $data['originLocationId'],
            'destination_location_id' => $data['destinationLocationId'],
            'status' => 'pending',
        ]);
        foreach ($data['items'] as $item) {
            $transfer->items()->create(collect($item)->mapWithKeys(fn ($v, $k) => [
                ['productId' => 'product_id', 'quantity' => 'quantity', 'title' => 'title', 'sku' => 'sku'][$k] => $v,
            ])->all());
        }

        return response()->json(['transfer' => ['id' => $transfer->id, 'transferNumber' => $transfer->transfer_number, 'status' => $transfer->status]], 201);
    }

    public function show(string $storeSlug, string $transferId): JsonResponse
    {
        $t = StockTransfer::findOrFail($transferId);

        return response()->json(['transfer' => ['id' => $t->id, 'transferNumber' => $t->transfer_number, 'status' => $t->status]]);
    }

    /** Move every pending item between the two locations (idempotent when received). */
    public function receive(string $storeSlug, string $transferId): JsonResponse
    {
        $t = StockTransfer::with('items')->findOrFail($transferId);
        $wasReceived = $t->status === 'received';
        $t = InventoryService::completeStockTransfer($t);

        return response()->json([
            'ok' => true,
            'status' => $t->status,
            'idempotent' => $wasReceived,
            'message' => $wasReceived ? 'Transfer was already received.' : 'All items moved and transfer marked received.',
        ]);
    }
}
