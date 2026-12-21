<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialSurvey extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'sosial';

    protected $fillable = [
        'code',
        'name',
        'period',
        'mode',
        'description',
        'is_active',
        'sort_order',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
            'sort_order' => 'int',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(SocialSurveyAssignment::class, 'social_survey_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
