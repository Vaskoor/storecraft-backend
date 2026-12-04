<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class InventorySavedView extends Model
{
    use HasUlids, BelongsToTenant;

    protected $table = 'inventory_saved_views';

    protected $fillable = ['name', 'location_id', 'health_filter', 'search', 'columns', 'locked'];

    protected $casts = [
        'columns' => 'array',
        'locked' => 'boolean',
    ];
}
