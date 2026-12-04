<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Domain extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'domain', 'type', 'status', 'ssl_status', 'is_primary',
        'redirect_to_primary', 'dns_records', 'verified_at',
    ];

    protected $casts = [
        'is_primary' => 'boolean',
        'redirect_to_primary' => 'boolean',
        'dns_records' => 'array',
        'verified_at' => 'datetime',
    ];
}
