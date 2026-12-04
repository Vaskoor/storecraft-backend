<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Alert extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = ['title', 'description', 'time', 'read', 'route'];

    protected $casts = ['read' => 'boolean'];
}
