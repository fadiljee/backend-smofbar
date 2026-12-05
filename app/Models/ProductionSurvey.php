<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionSurvey extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'produksi';

    protected $fillable = ['production_pillar_id', 'code', 'name', 'url', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'bool'];
    }

    public function pillar(): BelongsTo
    {
        return $this->belongsTo(ProductionPillar::class, 'production_pillar_id');
    }
}
