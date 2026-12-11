<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;

class NewsSource extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'nerwilis';

    protected $fillable = [
        'name',
        'url',
        'url_hash',
        'type',
        'is_active',
        'last_fetched_at',
        'last_status',
        'last_error',
        'last_items_count',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
            'last_fetched_at' => 'datetime',
        ];
    }
}
