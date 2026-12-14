<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class TeamCard extends Model implements TeamOwned
{
    protected $fillable = [
        'team_id',
        'section',
        'title',
        'description',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
            'sort_order' => 'int',
        ];
    }

    protected static function booted(): void
    {
        $flush = function (TeamCard $card): void {
            Page::where('team_id', $card->team_id)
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
