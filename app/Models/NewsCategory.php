<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NewsCategory extends Model
{
    /**
     * @var array<string, string>
     */
    public const DEFAULT_CATEGORIES = [
        'ekonomi' => 'Ekonomi',
        'pertambangan' => 'Pertambangan & Timah',
        'pertanian' => 'Pertanian & Perkebunan',
        'perikanan' => 'Perikanan',
        'pemerintahan' => 'Pemerintahan',
        'lingkungan' => 'Lingkungan',
        'ketenagakerjaan' => 'Ketenagakerjaan',
        'kemiskinan' => 'Kemiskinan & Bansos',
        'kesehatan' => 'Kesehatan & Stunting',
        'pendidikan' => 'Pendidikan',
        'kependudukan' => 'Kependudukan & Desa',
        'sosial' => 'Sosial & Kesejahteraan',
        'umum' => 'Umum',
    ];

    protected $fillable = ['slug', 'name'];

    public static function ensureDefaults(): void
    {
        foreach (self::DEFAULT_CATEGORIES as $slug => $name) {
            self::firstOrCreate(['slug' => $slug], ['name' => $name]);
        }
    }

    public static function resolveIdBySlug(?string $slug): ?int
    {
        $normalized = $slug !== null ? trim(strtolower($slug)) : '';
        if ($normalized === '') {
            return null;
        }

        if (isset(self::DEFAULT_CATEGORIES[$normalized])) {
            return self::firstOrCreate(
                ['slug' => $normalized],
                ['name' => self::DEFAULT_CATEGORIES[$normalized]]
            )->id;
        }

        return self::where('slug', $normalized)->value('id');
    }

    public function news(): HasMany
    {
        return $this->hasMany(News::class, 'news_category_id');
    }
}
