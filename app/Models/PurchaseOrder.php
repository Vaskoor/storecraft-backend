<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToTenant;

class PurchaseOrder extends Model
{
    use HasUlids, BelongsToTenant;

    public const STATUSES = ['ordered', 'partial', 'received'];

    protected $fillable = [
        'po_number', 'supplier', 'destination_location_id', 'status',
        'expected_date', 'notes',
    ];

    protected $casts = ['expected_date' => 'date'];

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }
}
