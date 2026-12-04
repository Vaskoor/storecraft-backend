<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class GiftCard extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'code', 'last_four', 'initial_value', 'balance', 'customer_name',
        'customer_email', 'active', 'expires_on',
    ];

    protected $casts = [
        'initial_value' => 'decimal:2',
        'balance' => 'decimal:2',
        'active' => 'boolean',
        'expires_on' => 'date',
    ];
}
