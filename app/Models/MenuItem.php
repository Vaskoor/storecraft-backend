<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    use HasUlids;

    protected $fillable = ['store_id', 'menu_id', 'label', 'target', 'position'];

    protected $casts = ['position' => 'integer'];

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }
}
