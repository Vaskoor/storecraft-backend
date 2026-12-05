<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Product::query()->with('levels');

        if ($status = $request->query('status')) {
            $q->where('status', $status);
        }
        if ($search = $request->query('search')) {
            $q->where(fn ($w) => $w->where('title', 'LIKE', "%{$search}%")
                ->orWhere('sku', 'LIKE', "%{$search}%")
                ->orWhere('vendor', 'LIKE', "%{$search}%"));
        }

        // stock-health filtering needs computed values, so filter the hydrated set
        $products = $request->query('health')
            ? $q->get()->filter(fn ($p) => $p->stockHealth() === $request->query('health'))->values()
            : $q->orderBy('created_at', 'desc')->get();

        return response()->json([
            'products' => $products->map(fn ($p) => $p->toCatalogArray())->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateProduct($request);
        $data['handle'] = Str::slug($data['title']).'-'.Str::lower(Str::random(5));
        $product = Product::create($data);

        if (isset($data['stock']) && $data['stock'] !== null) {
            $loc = \App\Support\TenantContext::store()->locations()->orderByDesc('is_default')->first();
            if ($loc) {
                InventoryService::adjust($product, $loc->id, (int) $data['stock'], 'Restock');
            }
        }

        return response()->json(['product' => $product->refresh()->toCatalogArray()], 201);
    }

    public function show(string $storeSlug, string $productId): JsonResponse
    {
        $product = Product::with('levels', 'variants')->findOrFail($productId);

        return response()->json(['product' => $product->toCatalogArray()]);
    }

    public function update(Request $request, string $storeSlug, string $productId): JsonResponse
    {
        $product = Product::findOrFail($productId);
        $data = $this->validateProduct($request, updating: true);
        $product->update($data);

        return response()->json(['product' => $product->refresh()->toCatalogArray()]);
    }

    public function destroy(string $storeSlug, string $productId): JsonResponse
    {
        $product = Product::findOrFail($productId);
        $product->delete();

        return response()->json(['ok' => true, 'deleted' => $productId]);
    }

    /** Port of generateProductVariants(): cartesian combos (cap 36), stock split, sku suffix. */
    public function generateVariants(Request $request, string $storeSlug, string $productId): JsonResponse
    {
        $product = Product::with('variants')->findOrFail($productId);
        $data = $request->validate([
            'options' => ['required', 'array', 'max:3'],
            'options.*.name' => ['required', 'string', 'max:60'],
            'options.*.values' => ['required', 'array', 'min:1', 'max:12'],
            'options.*.values.*' => ['string', 'max:60'],
        ]);

        $valid = collect($data['options'])
            ->map(fn ($o) => ['name' => trim($o['name']), 'values' => collect($o['values'])->map(fn ($v) => trim($v))->filter()->all()])
            ->filter(fn ($o) => $o['name'] !== '' && $o['values'] !== [])->values();

        if ($valid->isEmpty()) {
            return response()->json(['variants' => []]);
        }

        $combos = collect([[]]);
        foreach ($valid as $opt) {
            $combos = $combos->flatMap(fn ($prev) => collect($opt['values'])->map(fn ($v) => $prev + [$opt['name'] => $v]));
        }

        $baseStock = max(0, $product->totalAvailable());
        $perComboStock = max(1, (int) floor($baseStock / max(1, $combos->count())));
        $existing = $product->variants;

        $variants = $combos->take(36)->values()->map(function ($optMap, $index) use ($product, $existing, $perComboStock) {
            $title = implode(' / ', array_values($optMap));
            $matched = $existing->firstWhere('title', $title);
            if ($matched) {
                $matched->update(['options' => $optMap]);

                return $matched;
            }
            $skuSuffix = collect(array_values($optMap))
                ->map(fn ($val) => strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $val) ?? '', 0, 3)))
                ->implode('');

            return $product->variants()->create([
                'title' => $title,
                'options' => $optMap,
                'sku' => (($product->sku ?: 'SKU').'-'.($skuSuffix ?: (string) ($index + 1))),
                'price' => $product->price,
                'available' => $perComboStock,
            ]);
        });

        return response()->json([
            'variants' => $variants->map(fn ($v) => [
                'id' => $v->id, 'title' => $v->title, 'options' => $v->options,
                'sku' => $v->sku, 'price' => (float) $v->price, 'available' => $v->available,
            ]),
        ]);
    }

    public function profit(string $storeSlug, string $productId): JsonResponse
    {
        $product = Product::findOrFail($productId);
        $profit = $product->profitAndMargin();
        if ($profit === null) {
            return response()->json([
                'profit' => null,
                'marginPercent' => null,
                'message' => 'No cost-per-item set — profit cannot be calculated.',
            ]);
        }

        return response()->json(['price' => (float) $product->price, ...$profit]);
    }

    private function validateProduct(Request $request, bool $updating = false): array
    {
        $rules = [
            'title' => $updating ? ['sometimes', 'string', 'max:190'] : ['required', 'string', 'max:190'],
            'description' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'category' => ['sometimes', 'nullable', 'string', 'max:120'],
            'vendor' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sku' => ['sometimes', 'nullable', 'string', 'max:60'],
            'barcode' => ['sometimes', 'nullable', 'string', 'max:60'],
            'price' => $updating ? ['sometimes', 'numeric', 'min:0'] : ['required', 'numeric', 'min:0'],
            'compareAtPrice' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'costPerItem' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'chargeTax' => ['sometimes', 'boolean'],
            'continueSellingWhenOutOfStock' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(['active', 'draft', 'archived'])],
            'image' => ['sometimes', 'nullable', 'string', 'max:500'],
            'tags' => ['sometimes', 'array'],
            'stock' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'],
            'galleryImages' => ['sometimes', 'array'],
            'options' => ['sometimes', 'array'],
            'seo' => ['sometimes', 'array'],
            'shipping' => ['sometimes', 'array'],
            'categories' => ['sometimes', 'array'],
            'swatchGroups' => ['sometimes', 'array'],
            'attributes' => ['sometimes', 'array'],
            'warnings' => ['sometimes', 'array'],
            'sizeChart' => ['sometimes', 'array'],
            'tryOn' => ['sometimes', 'array'],
            'variants' => ['sometimes', 'array'],
        ];

        $data = $request->validate($rules);

        return collect($data)->mapWithKeys(fn ($v, $k) => [
            [
                'compareAtPrice' => 'compare_at_price',
                'costPerItem' => 'cost_per_item',
                'chargeTax' => 'charge_tax',
                'continueSellingWhenOutOfStock' => 'continue_selling_when_out_of_stock',
                'galleryImages' => 'gallery_images',
                'swatchGroups' => 'swatch_groups',
                'sizeChart' => 'size_chart',
                'tryOn' => 'try_on',
                'attributes' => 'product_attributes',
            ][$k] ?? $k => $v,
        ])->all();
    }
}
