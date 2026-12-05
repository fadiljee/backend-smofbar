<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsArchive extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'nerwilis';

    protected $table = 'news_archives';

    public $timestamps = false;

    protected $fillable = [
        'news_category_id',
        'title',
        'url',
        'url_hash',
        'title_hash',
        'source',
        'region',
        'summary',
        'image_url',
        'published_at',
        'fetched_at',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'fetched_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(NewsCategory::class, 'news_category_id');
    }
}
