<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToTenant;

class Order extends Model
{
    use HasUlids, BelongsToTenant;

    public const PAYMENT_STATUSES = ['paid', 'pending', 'refunded'];
    public const FULFILLMENT_STATUSES = ['fulfilled', 'unfulfilled', 'partial'];
    public const PAYMENT_METHODS = ['card', 'shop_pay', 'apple_pay', 'esewa', 'khalti', 'mobile_banking', 'fonepay_qr', 'cod'];

    protected $fillable = [
        'order_number', 'customer_name', 'customer_email', 'payment_status', 'payment_method',
        'payment_reference', 'payment_provider_detail', 'fulfillment_status', 'tracking_number',
        'shipping_method', 'discount_code', 'discount_amount', 'tax_amount', 'note',
        'customer_signed_in', 'total', 'shipping_city', 'shipping_address', 'placed_at',
    ];

    protected $casts = [
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'customer_signed_in' => 'boolean',
        'placed_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
