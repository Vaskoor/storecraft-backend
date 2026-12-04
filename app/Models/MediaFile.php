<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class MediaFile extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'name', 'url', 'mime_type', 'size_kb', 'width', 'height', 'alt_text', 'source',
    ];

    protected $casts = ['size_kb' => 'integer', 'width' => 'integer', 'height' => 'integer'];
}
