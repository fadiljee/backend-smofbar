<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class Link extends Model implements TeamOwned
{
    protected $fillable = [
        'team_id',
        'section',
        'title',
        'description',
        'url',
        'icon',
        'badge',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
        ];
    }

    protected static function booted(): void
    {
        $flush = function (Link $link): void {
            Page::where('team_id', $link->team_id)
                ->pluck('slug')
                ->each(fn (string $slug) => Cache::forget("page:{$slug}"));
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function ownerTeamCode(): string
    {
        return $this->team?->code ?? '*';
    }
}
