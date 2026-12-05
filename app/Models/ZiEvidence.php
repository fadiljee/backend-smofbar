<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ZiEvidence extends Model implements TeamOwned
{
    use OwnedByTeam;

    protected $table = 'zi_evidences';

    public static string $ownerTeam = 'rb';

    protected $fillable = ['zi_pillar_id', 'year', 'title', 'url', 'status'];

    public function pillar(): BelongsTo
    {
        return $this->belongsTo(ZiPillar::class, 'zi_pillar_id');
    }
}
