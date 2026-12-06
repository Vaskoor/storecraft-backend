<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Store;

/**
 * Analytics summary — includes the profit/margin calculation ported from
 * calculateProfitAndMargin(): no cost basis → null profit; margin = profit/price.
 */
class AnalyticsService
{
    public function summary(Store $store): array
    {
        $orders = $store->orders()->with('items')->get();
        $paid = $orders->where('payment_status', '!=', 'refunded');

        $revenue = round((float) $paid->sum('total'), 2);
        $orderCount = $orders->count();
        $aov = $orderCount > 0 ? round($revenue / $orderCount, 2) : 0.0;

        // Profit = Σ (line price − product cost) × qty, where cost is known
        $profit = 0.0;
        $costedLines = 0;
        foreach ($paid as $order) {
            foreach ($order->items as $item) {
                $product = $item->product_id ? \App\Models\Product::find($item->product_id) : null;
                $cost = $product?->cost_per_item !== null ? (float) $product->cost_per_item : null;
                if ($cost !== null && $cost > 0) {
                    $profit += ((float) $item->price - $cost) * (int) $item->quantity;
                    $costedLines++;
                }
            }
        }
        $profit = round($profit, 2);
        $marginPercent = $revenue > 0 && $costedLines > 0 ? round(($profit / $revenue) * 100, 1) : null;

        $topProducts = OrderItem::whereIn('order_id', $paid->pluck('id')->all())
            ->selectRaw('title, SUM(quantity) as qty, SUM(quantity * price) as revenue')
            ->groupBy('title')
            ->orderByDesc('qty')
            ->limit(5)
            ->get()
            ->map(fn ($r) => ['title' => $r->title, 'quantity' => (int) $r->qty, 'revenue' => round((float) $r->revenue, 2)])
            ->values();

        $byStatus = [
            'paid' => $orders->where('payment_status', 'paid')->count(),
            'pending' => $orders->where('payment_status', 'pending')->count(),
            'refunded' => $orders->where('payment_status', 'refunded')->count(),
        ];

        $campaigns = Campaign::all()->map(fn ($c) => [
            'name' => $c->name,
            'channel' => $c->channel,
            'status' => $c->status,
            'sessions' => (int) $c->sessions,
            'conversions' => (int) $c->conversions,
            'attributedSales' => (float) $c->attributed_sales,
            'roas' => $c->budget > 0 ? round((float) $c->attributed_sales / (float) $c->budget, 2) : null,
        ]);

        return [
            'revenue' => $revenue,
            'orders' => $orderCount,
            'averageOrderValue' => $aov,
            'profit' => $costedLines > 0 ? $profit : null,
            'marginPercent' => $marginPercent,
            'paymentStatusBreakdown' => $byStatus,
            'topProducts' => $topProducts,
            'campaigns' => $campaigns,
            'customerCount' => $store->customers()->count(),
        ];
    }
}
