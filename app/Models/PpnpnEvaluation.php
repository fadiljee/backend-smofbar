<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PpnpnEvaluation extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'sdm';

    protected $fillable = ['employee_id', 'evaluator_id', 'year', 'semester', 'scores', 'final_score', 'notes'];

    protected function casts(): array
    {
        return [
            'scores' => 'array',
            'final_score' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }
}
