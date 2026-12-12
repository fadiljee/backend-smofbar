<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    use MassPrunable;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action',
        'subject_type',
        'subject_id',
        'ip',
        'user_agent',
        'properties',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function prunable(): Builder
    {
        $days = max(30, (int) env('ACTIVITY_LOG_RETENTION_DAYS', 180));

        return static::where('created_at', '<', now()->subDays($days));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
