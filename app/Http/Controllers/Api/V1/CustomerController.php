<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $customers = Customer::query()
            ->when($request->query('search'), fn ($q, $v) => $q->where(fn ($w) => $w
                ->where('name', 'LIKE', "%{$v}%")
                ->orWhere('email', 'LIKE', "%{$v}%")))
            ->orderBy('created_at', 'desc')->get();

        return response()->json([
            'customers' => $customers->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'phone' => $c->phone,
                'city' => $c->city, 'country' => $c->country, 'ordersCount' => $c->orders_count,
                'totalSpent' => (float) $c->total_spent, 'acceptsMarketing' => (bool) $c->accepts_marketing,
                'hasAccount' => (bool) $c->has_account, 'note' => $c->note,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:120'],
            'acceptsMarketing' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $customer = Customer::create(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['acceptsMarketing' => 'accepts_marketing'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['customer' => ['id' => $customer->id, 'name' => $customer->name, 'email' => $customer->email]], 201);
    }

    public function show(string $storeSlug, string $customerId): JsonResponse
    {
        $c = Customer::findOrFail($customerId);

        return response()->json(['customer' => ['id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'ordersCount' => $c->orders_count, 'totalSpent' => (float) $c->total_spent]]);
    }

    public function update(Request $request, string $storeSlug, string $customerId): JsonResponse
    {
        $customer = Customer::findOrFail($customerId);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:190'],
            'email' => ['sometimes', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'city' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:120'],
            'acceptsMarketing' => ['sometimes', 'boolean'],
            'hasAccount' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $customer->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['acceptsMarketing' => 'accepts_marketing', 'hasAccount' => 'has_account'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'id' => $customer->id]);
    }

    public function destroy(string $storeSlug, string $customerId): JsonResponse
    {
        Customer::findOrFail($customerId)->delete();

        return response()->json(['ok' => true, 'deleted' => $customerId]);
    }
}
