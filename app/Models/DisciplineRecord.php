<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisciplineRecord extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'sdm';

    protected $fillable = ['employee_id', 'period', 'type', 'minutes', 'notes', 'recorded_by'];

    protected function casts(): array
    {
        return ['period' => 'date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
