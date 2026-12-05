<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class Page extends Model
{
    protected $fillable = [
        'code',
        'slug',
        'title',
        'subtitle',
        'team_id',
        'in_more_menu',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'in_more_menu' => 'bool',
            'is_active' => 'bool',
        ];
    }

    protected static function booted(): void
    {
        $flush = function (Page $page): void {
            Cache::forget("page:{$page->slug}");
            if ($page->isDirty('slug') && $page->getOriginal('slug')) {
                Cache::forget('page:'.$page->getOriginal('slug'));
            }
        };

        static::saved($flush);
        static::deleted($flush);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
