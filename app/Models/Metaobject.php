<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Metaobject extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'definition_type', 'handle', 'display_name', 'fields', 'status',
    ];

    protected $casts = ['fields' => 'array'];
}
