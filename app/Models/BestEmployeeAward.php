<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BestEmployeeAward extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'sdm';

    protected $fillable = ['employee_id', 'year', 'quarter', 'score', 'rank'];

    protected function casts(): array
    {
        return ['score' => 'decimal:2'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
