<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvaluationResponse extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'evaluasi';

    protected $fillable = [
        'evaluation_period_id',
        'user_id',
        'access',
        'display',
        'ease',
        'editing',
        'features',
        'comment',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(EvaluationPeriod::class, 'evaluation_period_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
