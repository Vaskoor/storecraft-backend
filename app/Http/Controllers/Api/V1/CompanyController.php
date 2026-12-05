<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\B2BCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'companies' => B2BCompany::all()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'contactName' => $c->contact_name,
                'contactEmail' => $c->contact_email, 'city' => $c->city,
                'paymentTerms' => $c->payment_terms, 'catalogDiscountPercent' => (float) $c->catalog_discount_percent,
                'taxExempt' => (bool) $c->tax_exempt, 'totalSpent' => (float) $c->total_spent,
                'ordersCount' => $c->orders_count,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'contactName' => ['nullable', 'string', 'max:190'],
            'contactEmail' => ['nullable', 'email', 'max:190'],
            'city' => ['nullable', 'string', 'max:120'],
            'paymentTerms' => ['sometimes', 'string', 'max:40'],
            'catalogDiscountPercent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'taxExempt' => ['sometimes', 'boolean'],
        ]);
        $company = B2BCompany::create(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['contactName' => 'contact_name', 'contactEmail' => 'contact_email', 'paymentTerms' => 'payment_terms', 'catalogDiscountPercent' => 'catalog_discount_percent', 'taxExempt' => 'tax_exempt'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['company' => ['id' => $company->id, 'name' => $company->name]], 201);
    }

    public function update(Request $request, string $storeSlug, string $companyId): JsonResponse
    {
        $company = B2BCompany::findOrFail($companyId);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:190'],
            'contactName' => ['nullable', 'string', 'max:190'],
            'contactEmail' => ['nullable', 'email', 'max:190'],
            'city' => ['nullable', 'string', 'max:120'],
            'paymentTerms' => ['sometimes', 'string', 'max:40'],
            'catalogDiscountPercent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'taxExempt' => ['sometimes', 'boolean'],
        ]);
        $company->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['contactName' => 'contact_name', 'contactEmail' => 'contact_email', 'paymentTerms' => 'payment_terms', 'catalogDiscountPercent' => 'catalog_discount_percent', 'taxExempt' => 'tax_exempt'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'id' => $company->id]);
    }

    public function destroy(string $storeSlug, string $companyId): JsonResponse
    {
        B2BCompany::findOrFail($companyId)->delete();

        return response()->json(['ok' => true, 'deleted' => $companyId]);
    }
}
