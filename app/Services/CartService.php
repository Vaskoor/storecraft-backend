<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\Store;

/**
 * Pricing engine — exact port of calculateCartTotals() from the Storecraft
 * frontend business logic:
 *   subtotal = Σ price*qty
 *   discount validated (unknown / inactive / min-subtotal), then
 *     percentage → subtotal*value/100, fixed → min(subtotal, value)
 *   shipping: standard NPR 150 / USD 12, express NPR 350 / USD 24;
 *     free when subtotal ≥ threshold or subtotal == 0;
 *     free_shipping discount forces 0
 *   tax: taxable ratio = Σ chargeable lines / subtotal, applied to
 *     discounted subtotal, scaled by taxRatePercent
 */
class CartService
{
    public function calculate(
        array $items,          // [{productId|price, qty, chargeTax}]
        $discounts,            // iterable<Discount>
        string $appliedCode = '',
        string $shippingMethod = 'standard',
        float $taxRatePercent = 8.25,
        ?float $freeShippingThreshold = null,
        string $currency = 'USD'
    ): array {
        $subtotal = round(array_sum(array_map(
            fn ($it) => (float) $it['price'] * (int) $it['qty'],
            $items
        )), 2);

        $code = strtoupper(trim($appliedCode));
        $applied = null;
        $discountError = null;
        $discountAmount = 0.0;

        if ($code !== '') {
            $found = null;
            foreach ($discounts as $d) {
                if (strtoupper($d->code) === $code) {
                    $found = $d;
                    break;
                }
            }
            if ($found === null) {
                $discountError = "Code \"{$code}\" not found.";
            } elseif (! $found->active) {
                $discountError = "Code \"{$code}\" is currently inactive.";
            } elseif ($subtotal < (float) $found->min_subtotal) {
                $sym = $currency === 'NPR' ? 'Rs.' : '$';
                $min = number_format((float) $found->min_subtotal, 0);
                $discountError = "Minimum subtotal of {$sym}{$min} required for {$found->code}.";
            } else {
                $applied = $found;
                if ($found->type === 'percentage') {
                    $discountAmount = round(($subtotal * (float) $found->value) / 100, 2);
                } elseif ($found->type === 'fixed') {
                    $discountAmount = min($subtotal, round((float) $found->value, 2));
                }
            }
        }

        $threshold = $freeShippingThreshold ?? ($currency === 'NPR' ? 5000.0 : 150.0);
        $standardRate = $currency === 'NPR' ? 150.0 : 12.0;
        $expressRate = $currency === 'NPR' ? 350.0 : 24.0;
        $shipping = $shippingMethod === 'express'
            ? $expressRate
            : ($subtotal >= $threshold || $subtotal === 0.0 ? 0.0 : $standardRate);
        if ($applied && $applied->type === 'free_shipping') {
            $shipping = 0.0;
        }

        $discountedSubtotal = max(0.0, $subtotal - $discountAmount);
        $chargeable = array_sum(array_map(
            fn ($it) => ($it['chargeTax'] ?? true) ? (float) $it['price'] * (int) $it['qty'] : 0.0,
            $items
        ));
        $taxableRatio = $subtotal > 0 ? $chargeable / $subtotal : 1.0;
        $taxableBase = $discountedSubtotal * $taxableRatio;
        $taxAmount = round(($taxableBase * max(0.0, $taxRatePercent)) / 100, 2);
        $total = round($discountedSubtotal + $shipping + $taxAmount, 2);

        return [
            'subtotal' => $subtotal,
            'discountAmount' => $discountAmount,
            'shippingCost' => round($shipping, 2),
            'taxAmount' => $taxAmount,
            'total' => $total,
            'appliedDiscount' => $applied?->only(['id', 'code', 'title', 'type', 'value', 'min_subtotal']),
            'discountError' => $discountError,
        ];
    }

    /** Convenience: resolve the store's current discounts + tax settings and calculate. */
    public function calculateForStore(Store $store, array $items, string $code = '', string $shippingMethod = 'standard'): array
    {
        $settings = $store->checkout_settings ?? [];
        $taxRate = (float) ($settings['taxRatePercent'] ?? ($store->currency === 'NPR' ? 13 : 8.25));

        return $this->calculate(
            $items,
            Discount::where('active', true)->get(),
            $code,
            $shippingMethod,
            $taxRate,
            (float) $store->free_shipping_threshold,
            $store->currency
        );
    }
}
