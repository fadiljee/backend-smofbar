<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Innovation extends Model
{
    protected $fillable = [
        'slug',
        'code',
        'name',
        'category',
        'description',
        'href',
        'internal_page_id',
        'logo_src',
        'icon_key',
        'is_flagship',
        'flagship_style',
        'highlights',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_flagship' => 'bool',
            'is_active' => 'bool',
            'highlights' => 'array',
        ];
    }

    protected static function booted(): void
    {
        $flush = fn () => Cache::forget('innovations:active');
        static::saved($flush);
        static::deleted($flush);
    }
}
