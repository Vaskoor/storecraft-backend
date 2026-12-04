<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToTenant;
use App\Services\InventoryService;

class Product extends Model
{
    use HasUlids, BelongsToTenant;

    protected $table = 'products';

    protected $fillable = [
        'title', 'handle', 'description', 'category', 'taxonomy_path', 'tags', 'vendor',
        'sku', 'barcode', 'bin_name', 'price', 'compare_at_price', 'cost_per_item',
        'charge_tax', 'continue_selling_when_out_of_stock', 'status', 'image', 'gallery_images',
        'track_inventory', 'committed', 'incoming', 'options', 'seo', 'shipping',
        'categories', 'swatch_groups', 'product_attributes', 'warnings', 'size_chart', 'try_on',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'cost_per_item' => 'decimal:2',
        'tags' => 'array',
        'gallery_images' => 'array',
        'options' => 'array',
        'seo' => 'array',
        'shipping' => 'array',
        'categories' => 'array',
        'swatch_groups' => 'array',
        'product_attributes' => 'array',
        'warnings' => 'array',
        'size_chart' => 'array',
        'try_on' => 'array',
        'charge_tax' => 'boolean',
        'continue_selling_when_out_of_stock' => 'boolean',
        'track_inventory' => 'boolean',
        'committed' => 'integer',
        'incoming' => 'integer',
    ];

    public function levels(): HasMany
    {
        return $this->hasMany(InventoryLevel::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(InventoryAdjustment::class);
    }

    public function totalAvailable(): int
    {
        return (int) $this->levels()->sum('available');
    }

    public function stockHealth(): string
    {
        return InventoryService::stockHealth($this->totalAvailable());
    }

    public function profitAndMargin(): ?array
    {
        $cost = $this->cost_per_item !== null ? (float) $this->cost_per_item : null;
        if ($cost === null || $cost <= 0) {
            return null;
        }
        $price = (float) $this->price;
        $profit = round($price - $cost, 2);
        $margin = $price > 0 ? round(($profit / $price) * 100, 1) : 0;

        return ['profit' => $profit, 'marginPercent' => $margin];
    }

    public function toCatalogArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'handle' => $this->handle,
            'description' => $this->description,
            'category' => $this->category,
            'tags' => $this->tags ?? [],
            'vendor' => $this->vendor,
            'sku' => $this->sku,
            'price' => (float) $this->price,
            'compareAtPrice' => $this->compare_at_price !== null ? (float) $this->compare_at_price : null,
            'costPerItem' => $this->cost_per_item !== null ? (float) $this->cost_per_item : null,
            'status' => $this->status,
            'image' => $this->image,
            'chargeTax' => (bool) $this->charge_tax,
            'trackInventory' => (bool) $this->track_inventory,
            'committed' => (int) $this->committed,
            'incoming' => (int) $this->incoming,
            'inventoryByLocation' => $this->levels->mapWithKeys(
                fn (InventoryLevel $l) => [$l->location_id => (int) $l->available]
            )->all(),
            'totalAvailable' => $this->totalAvailable(),
            'stockHealth' => $this->stockHealth(),
            'profit' => $this->profitAndMargin(),
            'galleryImages' => $this->gallery_images ?? [],
            'options' => $this->options ?? [],
            'variants' => $this->variants->map(fn ($v) => $v->toVariantArray())->values()->all(),
            'categories' => $this->categories ?? [],
            'swatchGroups' => $this->swatch_groups ?? [],
            'attributes' => $this->product_attributes ?? [],
            'warnings' => $this->warnings ?? [],
            'sizeChart' => $this->size_chart ?? [],
            'tryOn' => $this->try_on,
            'seo' => $this->seo,
            'shipping' => $this->shipping,
            'createdAt' => $this->created_at?->toISOString(),
        ];
    }
}
