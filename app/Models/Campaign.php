<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Campaign extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'name', 'channel', 'status', 'budget', 'sessions', 'conversions', 'attributed_sales',
    ];

    protected $casts = [
        'budget' => 'decimal:2',
        'attributed_sales' => 'decimal:2',
        'sessions' => 'integer',
        'conversions' => 'integer',
    ];
}
