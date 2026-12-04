<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class StorePage extends Model
{
    use HasUlids, BelongsToTenant;

    protected $table = 'pages';

    protected $fillable = [
        'title', 'handle', 'template', 'published',
        'seo_title', 'seo_description', 'summary',
    ];

    protected $casts = ['published' => 'boolean'];
}
