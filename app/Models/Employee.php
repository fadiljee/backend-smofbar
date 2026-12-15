<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model implements TeamOwned
{
    use HasFactory, OwnedByTeam, SoftDeletes;

    public static string $ownerTeam = 'sdm';

    protected $fillable = [
        'nip',
        'nip_bps',
        'name',
        'email',
        'personal_email',
        'position',
        'division',
        'grade',
        'rank',
        'status',
        'phone',
        'bank_name',
        'bank_account_number',
        'official_vehicle',
        'vehicle_plate',
        'npwp',
        'nik',
        'tmt_bps_babar',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
            'tmt_bps_babar' => 'date:Y-m-d',
        ];
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function discipline(): HasMany
    {
        return $this->hasMany(DisciplineRecord::class);
    }

    public function awards(): HasMany
    {
        return $this->hasMany(BestEmployeeAward::class);
    }

    public function ppnpnEvals(): HasMany
    {
        return $this->hasMany(PpnpnEvaluation::class);
    }
}
