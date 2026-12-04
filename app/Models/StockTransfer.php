<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToTenant;

class StockTransfer extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'transfer_number', 'origin_location_id', 'destination_location_id',
        'status', 'created_at',
    ];

    public const STATUSES = ['pending', 'received'];

    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }
}
