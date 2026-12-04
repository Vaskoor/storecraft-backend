<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToTenant;

class Theme extends Model
{
    use HasUlids, BelongsToTenant;

    protected $fillable = [
        'name', 'category', 'author', 'version', 'is_custom', 'role',
        'description', 'settings', 'app_embeds', 'last_saved_at',
    ];

    protected $casts = [
        'is_custom' => 'boolean',
        'settings' => 'array',
        'app_embeds' => 'array',
        'last_saved_at' => 'datetime',
    ];

    public function sections(): HasMany
    {
        return $this->hasMany(ThemeSection::class)->orderBy('position');
    }
}
