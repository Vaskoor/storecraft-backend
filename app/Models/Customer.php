<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Customer extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'name', 'email', 'phone', 'city', 'country', 'orders_count',
        'total_spent', 'accepts_marketing', 'has_account', 'note',
    ];

    protected $casts = [
        'orders_count' => 'integer',
        'total_spent' => 'decimal:2',
        'accepts_marketing' => 'boolean',
        'has_account' => 'boolean',
    ];
}
