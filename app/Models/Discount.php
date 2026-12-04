<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Discount extends Model
{
    use HasUlids, BelongsToTenant;

    public const TYPES = ['percentage', 'fixed', 'free_shipping'];

    protected $fillable = [
        'code', 'title', 'type', 'value', 'min_subtotal', 'usage_count', 'active', 'ends_at',
    ];

    protected $casts = [
        'value' => 'decimal:2',
        'min_subtotal' => 'decimal:2',
        'usage_count' => 'integer',
        'active' => 'boolean',
        'ends_at' => 'datetime',
    ];
}
