<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialSurveyAssignment extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'sosial';

    protected $fillable = [
        'social_survey_id',
        'row_key',
        'kecamatan',
        'desa',
        'sls_code',
        'sls_name',
        'nks',
        'ppl_name',
        'pml_name',
        'target',
        'realisasi',
        'open_count',
        'draft_count',
        'submitted_count',
        'rejected_count',
        'approved_count',
        'notes',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'target' => 'int',
            'realisasi' => 'int',
            'open_count' => 'int',
            'draft_count' => 'int',
            'submitted_count' => 'int',
            'rejected_count' => 'int',
            'approved_count' => 'int',
            'sort_order' => 'int',
        ];
    }

    public function survey(): BelongsTo
    {
        return $this->belongsTo(SocialSurvey::class, 'social_survey_id');
    }

    public static function makeRowKey(
        string $kecamatan,
        ?string $slsCode,
        ?string $nks,
        string $pplName,
        ?string $desa = null
    ): string {
        $parts = [
            strtolower(trim($kecamatan)),
            strtolower(trim((string) $desa)),
            strtolower(trim((string) $slsCode)),
            strtolower(trim((string) $nks)),
            strtolower(trim($pplName)),
        ];

        return substr(implode('|', $parts), 0, 160);
    }
}
