<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AbandonedCheckoutItem extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'store_id', 'abandoned_checkout_id', 'product_id', 'title', 'sku', 'quantity', 'price',
    ];

    protected $casts = ['quantity' => 'integer', 'price' => 'decimal:2'];

    public function checkout(): BelongsTo
    {
        return $this->belongsTo(AbandonedCheckout::class, 'abandoned_checkout_id');
    }
}
