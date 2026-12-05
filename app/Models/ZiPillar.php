<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ZiPillar extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'rb';

    protected $fillable = ['type', 'name', 'sort_order'];

    public function evidences(): HasMany
    {
        return $this->hasMany(ZiEvidence::class);
    }
}
