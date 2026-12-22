<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class TeamCard extends Model implements TeamOwned
{
    public const SPAN_OPTIONS = ['half', 'full', 'third'];

    public const VARIANT_OPTIONS = ['default', 'mint', 'dark', 'outline'];

    public const ITEM_STYLE_OPTIONS = ['pills', 'list', 'grid', 'compact'];

    public const ICON_OPTIONS = [
        'none',
        'folder',
        'spreadsheet',
        'chart',
        'users',
        'map',
        'shield',
        'globe',
        'megaphone',
        'clipboard',
        'book',
        'building',
    ];

    public const ICON_TONE_OPTIONS = ['mint', 'brand', 'teal', 'neutral', 'dark'];

    protected $fillable = [
        'team_id',
        'section',
        'title',
        'description',
        'display_config',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'display_config' => 'array',
            'is_active' => 'bool',
            'sort_order' => 'int',
        ];
    }

    /**
     * Whitelist and normalize customizable card display options.
     *
     * @param  array<string, mixed>|null  $raw
     * @return array<string, mixed>|null
     */
    public static function sanitizeDisplayConfig(?array $raw): ?array
    {
        if ($raw === null) {
            return null;
        }

        $clean = [];

        $enums = [
            'span' => self::SPAN_OPTIONS,
            'variant' => self::VARIANT_OPTIONS,
            'item_style' => self::ITEM_STYLE_OPTIONS,
            'icon' => self::ICON_OPTIONS,
            'icon_tone' => self::ICON_TONE_OPTIONS,
        ];

        foreach ($enums as $key => $allowed) {
            if (isset($raw[$key]) && is_string($raw[$key]) && in_array($raw[$key], $allowed, true)) {
                $clean[$key] = $raw[$key];
            }
        }

        if (isset($raw['kicker']) && is_string($raw['kicker'])) {
            $kicker = mb_substr(trim($raw['kicker']), 0, 80);
            if ($kicker !== '') {
                $clean['kicker'] = $kicker;
            }
        }

        if (isset($raw['badge_text']) && is_string($raw['badge_text'])) {
            $badgeText = mb_substr(trim($raw['badge_text']), 0, 40);
            if ($badgeText !== '') {
                $clean['badge_text'] = $badgeText;
            }
        }

        if (array_key_exists('show_count', $raw) && $raw['show_count'] !== null) {
            $bool = is_bool($raw['show_count'])
                ? $raw['show_count']
                : filter_var($raw['show_count'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($bool !== null) {
                $clean['show_count'] = $bool;
            }
        }

        return $clean === [] ? null : $clean;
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
