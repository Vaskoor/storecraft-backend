<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;

class ProductVariant extends Model
{
    use HasUlids, BelongsToTenant;

    protected $table = 'product_variants';

    protected $fillable = [
        'product_id', 'title', 'options', 'sku', 'barcode', 'price',
        'compare_at_price', 'cost_per_item', 'available', 'image', 'seo', 'swatch',
    ];

    protected $casts = [
        'options' => 'array',
        'seo' => 'array',
        'swatch' => 'array',
        'price' => 'decimal:2',
        'compare_at_price' => 'decimal:2',
        'cost_per_item' => 'decimal:2',
        'available' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function toVariantArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'options' => $this->options ?? [],
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'price' => (float) $this->price,
            'compareAtPrice' => $this->compare_at_price !== null ? (float) $this->compare_at_price : null,
            'costPerItem' => $this->cost_per_item !== null ? (float) $this->cost_per_item : null,
            'available' => (int) $this->available,
            'image' => $this->image,
            'seo' => $this->seo,
            'swatch' => $this->swatch,
        ];
    }
}
