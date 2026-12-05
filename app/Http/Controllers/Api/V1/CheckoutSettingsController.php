<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CheckoutSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'checkout' => \App\Support\TenantContext::store()->checkout_settings ?? Store::DEFAULT_CHECKOUT,
        ]);
    }

    /** Mirrors update_checkout_payments: patch-merge with method toggles. */
    public function update(Request $request): JsonResponse
    {
        $store = \App\Support\TenantContext::store();
        $data = $request->validate([
            'accountPolicy' => ['sometimes', Rule::in(['optional', 'required', 'guest_only'])],
            'enableShopPay' => ['sometimes', 'boolean'],
            'enableCards' => ['sometimes', 'boolean'],
            'enableApplePay' => ['sometimes', 'boolean'],
            'enableCod' => ['sometimes', 'boolean'],
            'enableEsewa' => ['sometimes', 'boolean'],
            'esewaMerchantCode' => ['sometimes', 'nullable', 'string', 'max:60'],
            'esewaSandbox' => ['sometimes', 'boolean'],
            'enableKhalti' => ['sometimes', 'boolean'],
            'khaltiPublicKey' => ['sometimes', 'nullable', 'string', 'max:190'],
            'khaltiMerchantName' => ['sometimes', 'nullable', 'string', 'max:190'],
            'enableMobileBanking' => ['sometimes', 'boolean'],
            'mobileBankingBanks' => ['sometimes', 'array', 'max:50'],
            'mobileBankingAccountName' => ['sometimes', 'nullable', 'string', 'max:190'],
            'mobileBankingAccountNumber' => ['sometimes', 'nullable', 'string', 'max:60'],
            'enableFonepayQr' => ['sometimes', 'boolean'],
            'fonepayMerchantCode' => ['sometimes', 'nullable', 'string', 'max:60'],
            'customQrImageUrl' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'customQrLabel' => ['sometimes', 'nullable', 'string', 'max:120'],
            'requirePhone' => ['sometimes', 'boolean'],
            'enableOrderNotes' => ['sometimes', 'boolean'],
            'enableDiscountCodes' => ['sometimes', 'boolean'],
            'taxRatePercent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'testMode' => ['sometimes', 'boolean'],
        ]);

        $checkout = array_merge(
            $store->checkout_settings ?? Store::DEFAULT_CHECKOUT,
            $data
        );
        $store->update(['checkout_settings' => $checkout]);

        return response()->json(['checkout' => $store->refresh()->checkout_settings]);
    }
}
