<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Market extends Model
{
    use HasUlids, BelongsToTenant;

    protected $table = 'markets';

    protected $fillable = [
        'name', 'country_code', 'currency', 'active',
        'tax_rate_percent', 'shipping_note', 'is_primary',
    ];

    protected $casts = [
        'active' => 'boolean',
        'tax_rate_percent' => 'decimal:2',
        'is_primary' => 'boolean',
    ];
}
