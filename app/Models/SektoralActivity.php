<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SektoralActivity extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'pss';

    protected $fillable = [
        'batch_year',
        'row_number',
        'kl_pemda',
        'kl_category',
        'producer_unit',
        'division',
        'title',
        'period',
        'last_activity_year',
        'collection_method',
        'main_indicator',
        'is_priority',
        'data_utilization',
        'active_2026',
        'latest_year',
        'planned_2027',
        'romantik_pengajuan',
        'romantik_rekomendasi',
        'romantik_komitmen',
        'metadata_input',
        'metadata_perinda',
        'metadata_sirusa',
        'metadata_url',
        'is_new_romantik',
        'notes',
        'sort_order',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'batch_year' => 'integer',
            'row_number' => 'integer',
            'last_activity_year' => 'integer',
            'collection_method' => 'integer',
            'is_priority' => 'boolean',
            'data_utilization' => 'integer',
            'latest_year' => 'integer',
            'planned_2027' => 'boolean',
            'romantik_pengajuan' => 'boolean',
            'romantik_rekomendasi' => 'boolean',
            'romantik_komitmen' => 'boolean',
            'metadata_input' => 'boolean',
            'metadata_perinda' => 'boolean',
            'metadata_sirusa' => 'boolean',
            'is_new_romantik' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function romantikProgress(): int
    {
        return (int) $this->romantik_pengajuan
            + (int) $this->romantik_rekomendasi
            + (int) $this->romantik_komitmen;
    }

    public function metadataProgress(): int
    {
        return (int) $this->metadata_input
            + (int) $this->metadata_perinda
            + (int) $this->metadata_sirusa;
    }

    public static function inferKlCategory(string $klPemda): string
    {
        return stripos($klPemda, 'Pemerintah Daerah Kabupaten Bangka Barat') !== false
            ? 'pemda'
            : 'vertikal';
    }

    public static function normalizeKlPemda(string $raw): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($raw)) ?? '';
        if ($clean === '') {
            return 'Pemerintah Daerah Kabupaten Bangka Barat';
        }

        return str_ireplace('Komandoo Distrik Militer', 'Komando Distrik Militer', $clean);
    }

    public static function normalizePeriod(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $clean = strtolower(preg_replace('/\s+/', ' ', trim($raw)) ?? '');
        if ($clean === '') {
            return null;
        }

        return match ($clean) {
            'tahunan' => 'Tahunan',
            'semester', 'semesteran' => 'Semesteran',
            'triwulan', 'triwulanan' => 'Triwulanan',
            'bulanan' => 'Bulanan',
            'harian' => 'Harian',
            default => ucfirst(trim($raw)),
        };
    }

    public static function normalizeProducerUnit(string $raw, ?string $fallback = null): string
    {
        $clean = preg_replace('/\s+/', ' ', trim($raw)) ?? '';
        if ($clean === '' && $fallback !== null) {
            $clean = preg_replace('/\s+/', ' ', trim($fallback)) ?? '';
        }

        $aliases = [
            'satpolpppk kabupaten bangka barat' => 'Satuan Polisi Pamong Praja dan Pemadam Kebakaran Kabupaten Bangka Barat',
            'satuan polisi pamong praja dan pemadam kebakaran' => 'Satuan Polisi Pamong Praja dan Pemadam Kebakaran Kabupaten Bangka Barat',
            'dinas pengendalian penduduk dan keluarga berencana pemberdayaan perempuan dan perlindungan anak kabupaten bangka barat' => 'Dinas Pemberdayaan Perempuan dan Perlindungan Anak, Pengendalian Penduduk dan Keluarga Berencana Kabupaten Bangka Barat',
            'komandoo distrik militer (kodim) 0431/bangka barat' => 'Komando Distrik Militer (KODIM) 0431/Bangka Barat',
        ];

        $key = strtolower($clean);
        if (isset($aliases[$key])) {
            return $aliases[$key];
        }

        return str_ireplace('Komandoo Distrik Militer', 'Komando Distrik Militer', $clean);
    }
}
