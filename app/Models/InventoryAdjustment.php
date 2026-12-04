<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class InventoryAdjustment extends Model
{
    use HasUlids, BelongsToTenant;

    public const REASONS = ['Correction', 'Restock', 'Damaged', 'Received', 'Order', 'Transfer'];

    protected $fillable = [
        'product_id', 'location_id', 'delta', 'new_available', 'reason',
    ];

    protected $casts = ['delta' => 'integer', 'new_available' => 'integer'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }
}
