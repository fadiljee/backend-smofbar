<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;

class SektoralModule extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'pss';

    protected $fillable = ['title', 'description', 'url', 'sort_order'];
}
