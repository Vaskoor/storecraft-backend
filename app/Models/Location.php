<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Location extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = ['name', 'city', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];
}
