<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;

class AgentRun extends Model
{
    use HasUlids, BelongsToTenant;

    public const STATUSES = ['completed', 'failed', 'mocked'];

    protected $fillable = [
        'user_id', 'prompt', 'reply', 'actions', 'status', 'error',
    ];

    protected $casts = ['actions' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
