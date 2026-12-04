<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'store_id', 'order_id', 'product_id', 'variant_id', 'variant_title',
        'title', 'sku', 'quantity', 'price', 'charge_tax',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'price' => 'decimal:2',
        'charge_tax' => 'boolean',
    ];
}
