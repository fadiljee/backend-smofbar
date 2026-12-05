<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;

class SektoralAgenda extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'pss';

    protected $fillable = ['year', 'series', 'title', 'scheduled_at', 'zoom_url', 'attendance_url', 'certificate_url'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime'];
    }
}
