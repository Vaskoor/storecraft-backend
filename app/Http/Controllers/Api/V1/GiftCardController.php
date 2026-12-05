<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GiftCardController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'giftCards' => GiftCard::all()->map(fn ($g) => [
                'id' => $g->id, 'code' => $g->code, 'lastFour' => $g->last_four,
                'initialValue' => (float) $g->initial_value, 'balance' => (float) $g->balance,
                'customerName' => $g->customer_name, 'customerEmail' => $g->customer_email,
                'active' => (bool) $g->active, 'expiresOn' => $g->expires_on?->toDateString(),
            ]),
        ]);
    }

    /** Code format: SCxx-xxxx-xxxx-xxxx (port of generateGiftCardCode). */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'initialValue' => ['required', 'numeric', 'min:1'],
            'customerName' => ['nullable', 'string', 'max:190'],
            'customerEmail' => ['nullable', 'email', 'max:190'],
            'expiresOn' => ['nullable', 'date'],
            'code' => ['nullable', 'string', 'max:30'],
        ]);

        $code = $data['code'] ?? null;
        if ($code && GiftCard::where('code', $code)->exists()) {
            return response()->json(['error' => 'Gift card code already exists.'], 409);
        }
        while (! $code) {
            $candidate = 'SC'.strtoupper(Str::random(2)).'-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4));
            if (! GiftCard::where('code', $candidate)->exists()) {
                $code = $candidate;
            }
        }

        $card = GiftCard::create([
            'code' => $code,
            'last_four' => substr($code, -4),
            'initial_value' => $data['initialValue'],
            'balance' => $data['initialValue'],
            'customer_name' => $data['customerName'] ?? null,
            'customer_email' => $data['customerEmail'] ?? null,
            'expires_on' => $data['expiresOn'] ?? null,
            'active' => true,
        ]);

        return response()->json(['giftCard' => ['id' => $card->id, 'code' => $card->code, 'balance' => (float) $card->balance]], 201);
    }

    public function show(string $storeSlug, string $giftCardId): JsonResponse
    {
        $g = GiftCard::findOrFail($giftCardId);

        return response()->json(['giftCard' => ['id' => $g->id, 'code' => $g->code, 'balance' => (float) $g->balance, 'active' => (bool) $g->active]]);
    }

    public function update(Request $request, string $storeSlug, string $giftCardId): JsonResponse
    {
        $card = GiftCard::findOrFail($giftCardId);
        $data = $request->validate([
            'active' => ['sometimes', 'boolean'],
            'customerName' => ['sometimes', 'nullable', 'string', 'max:190'],
            'customerEmail' => ['sometimes', 'nullable', 'email', 'max:190'],
            'expiresOn' => ['sometimes', 'nullable', 'date'],
        ]);
        $card->update(collect($data)->mapWithKeys(fn ($v, $k) => [
            ['customerName' => 'customer_name', 'customerEmail' => 'customer_email', 'expiresOn' => 'expires_on'][$k] ?? $k => $v,
        ])->all());

        return response()->json(['ok' => true, 'active' => (bool) $card->refresh()->active]);
    }

    /** Redeem part of the balance — fails when inactive, expired or over-balance. */
    public function redeem(Request $request, string $storeSlug, string $giftCardId): JsonResponse
    {
        $card = GiftCard::findOrFail($giftCardId);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01']]);

        if (! $card->active) {
            return response()->json(['error' => 'This gift card is inactive.'], 409);
        }
        if ($card->expires_on && $card->expires_on->isPast()) {
            return response()->json(['error' => 'This gift card has expired.'], 409);
        }
        $amount = round((float) $data['amount'], 2);
        if ($amount > (float) $card->balance) {
            return response()->json(['error' => 'Insufficient gift card balance.', 'balance' => (float) $card->balance], 409);
        }
        $card->decrement('balance', $amount);

        return response()->json(['ok' => true, 'redeemed' => $amount, 'balance' => (float) $card->refresh()->balance]);
    }
}
