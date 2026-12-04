<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToTenant;

class AbandonedCheckout extends Model
{
    use HasUlids, BelongsToTenant;

    public const RECOVERY_STATUSES = ['not_sent', 'sent', 'recovered'];

    protected $fillable = [
        'checkout_number', 'customer_name', 'customer_email',
        'recovery_status', 'total', 'city', 'abandoned_at',
    ];

    protected $casts = ['total' => 'decimal:2', 'abandoned_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(AbandonedCheckoutItem::class);
    }
}
