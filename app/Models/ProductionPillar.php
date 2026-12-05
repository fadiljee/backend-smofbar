<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionPillar extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'produksi';

    protected $fillable = ['name', 'sort_order'];

    public function surveys(): HasMany
    {
        return $this->hasMany(ProductionSurvey::class);
    }
}
