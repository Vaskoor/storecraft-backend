<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class InventoryLevel extends Model
{
    use BelongsToTenant;

    protected $fillable = ['product_id', 'location_id', 'available'];

    protected $casts = ['available' => 'integer'];
}
