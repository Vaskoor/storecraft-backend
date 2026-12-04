<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;

class ThemeSection extends Model
{
    use HasUlids, BelongsToTenant;

    public const GROUPS = ['header', 'template', 'footer'];

    protected $fillable = [
        'theme_id', 'template_id', 'section_id', 'type', 'label',
        'group', 'position', 'visible', 'locked', 'settings', 'blocks',
    ];

    protected $casts = [
        'position' => 'integer',
        'visible' => 'boolean',
        'locked' => 'boolean',
        'settings' => 'array',
        'blocks' => 'array',
    ];

    public function theme(): BelongsTo
    {
        return $this->belongsTo(Theme::class);
    }
}
