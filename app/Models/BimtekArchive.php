<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;

class BimtekArchive extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'pss';

    protected $fillable = ['year', 'title', 'url', 'held_at'];

    protected function casts(): array
    {
        return ['held_at' => 'date'];
    }
}
