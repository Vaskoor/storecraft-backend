<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class BlogPost extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'title', 'handle', 'author', 'category', 'excerpt',
        'published', 'published_at',
    ];

    protected $casts = [
        'published' => 'boolean',
        'published_at' => 'datetime',
    ];
}
