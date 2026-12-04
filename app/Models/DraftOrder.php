<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToTenant;

class DraftOrder extends Model
{
    use HasUlids, BelongsToTenant;

    public const STATUSES = ['open', 'invoice_sent', 'completed'];

    protected $fillable = [
        'draft_number', 'customer_name', 'customer_email', 'shipping_city',
        'status', 'total', 'note',
    ];

    protected $casts = ['total' => 'decimal:2'];

    public function items(): HasMany
    {
        return $this->hasMany(DraftOrderItem::class);
    }
}
