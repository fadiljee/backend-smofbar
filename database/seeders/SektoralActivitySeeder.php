<?php

namespace Database\Seeders;

use App\Models\SektoralActivity;
use Illuminate\Database\Seeder;

class SektoralActivitySeeder extends Seeder
{
    public function run(): void
    {
        if (SektoralActivity::where('batch_year', 2027)->exists()) {
            return;
        }

        $csvPath = database_path('seeders/data/sektoral-identifikasi-2027.csv');
        if (! is_file($csvPath)) {
            $this->command?->warn("CSV seeder tidak ditemukan: {$csvPath}");

            return;
        }

        $handle = fopen($csvPath, 'r');
        if ($handle === false) {
            return;
        }

        try {
            $header = fgetcsv($handle);
            if ($header === false) {
                return;
            }

            $lastProducerUnit = '';
            $sortOrder = 0;

            while (($row = fgetcsv($handle)) !== false) {
                $row = array_pad($row, 17, '');
                $clean = fn (int $idx): string => preg_replace(
                    '/\s+/',
                    ' ',
                    trim(ltrim((string) ($row[$idx] ?? ''), "\xEF\xBB\xBF"))
                ) ?? '';

                $title = $clean(2);
                if ($title === '') {
                    continue;
                }

                $rawNo = $clean(0);
                $rowNumber = preg_match('/(\d+)/', $rawNo, $m) ? (int) $m[1] : null;
                $isNewRomantik = $rowNumber === null;

                $klPemda = SektoralActivity::normalizeKlPemda($clean(1));
                $klCategory = SektoralActivity::inferKlCategory($klPemda);

                $rawUnit = $clean(5);
                $producerUnit = SektoralActivity::normalizeProducerUnit(
                    $rawUnit,
                    $lastProducerUnit !== '' ? $lastProducerUnit : $klPemda
                );
                if ($rawUnit !== '') {
                    $lastProducerUnit = $producerUnit;
                }

                $period = SektoralActivity::normalizePeriod($clean(3));
                $lastYear = preg_match('/^(20\d{2})$/', $clean(4), $m) ? (int) $m[1] : null;

                $rawMethod = $clean(6);
                $collectionMethod = in_array($rawMethod, ['1', '2', '3', '4'], true) ? (int) $rawMethod : null;

                $mainIndicator = $clean(7) !== '' ? mb_substr($clean(7), 0, 300) : null;

                $rawPriority = $clean(8);
                $isPriority = $rawPriority === '1' ? true : ($rawPriority === '2' ? false : null);

                $rawUtil = $clean(9);
                $dataUtilization = in_array($rawUtil, ['1', '2', '3'], true) ? (int) $rawUtil : null;

                $romantikDone = strtoupper($clean(10)) === 'TRUE';
                $metadataDone = strtoupper($clean(11)) === 'TRUE';

                $rawActive2026 = $clean(12);
                $active2026 = match (strtolower($rawActive2026)) {
                    'ya' => 'Ya',
                    'tidak' => 'Tidak',
                    'duplikat' => 'Duplikat',
                    default => null,
                };

                $latestYear = preg_match('/^(20\d{2})$/', $clean(13), $m) ? (int) $m[1] : null;

                $rawPlanned2027 = strtoupper($clean(14));
                $planned2027 = $rawPlanned2027 === 'TRUE'
                    ? true
                    : ($rawPlanned2027 === 'FALSE' ? false : null);

                $rawDivision = $clean(15);
                $rawNotes = $clean(16);
                $division = $rawDivision !== '' ? $rawDivision : null;
                $notes = $rawNotes !== '' ? $rawNotes : null;

                // Perbaiki data salah kolom pada CSV (contoh: "2027 tidak" di kolom Bidang/Bagian)
                if ($division !== null && strtolower($division) === '2027 tidak') {
                    $notes = $notes !== null ? "{$notes}; {$division}" : $division;
                    $division = null;
                }

                $sortOrder++;

                SektoralActivity::create([
                    'batch_year' => 2027,
                    'row_number' => $rowNumber,
                    'kl_pemda' => mb_substr($klPemda, 0, 200),
                    'kl_category' => $klCategory,
                    'producer_unit' => mb_substr($producerUnit, 0, 240),
                    'division' => $division !== null ? mb_substr($division, 0, 200) : null,
                    'title' => mb_substr($title, 0, 320),
                    'period' => $period !== null ? mb_substr($period, 0, 40) : null,
                    'last_activity_year' => $lastYear,
                    'collection_method' => $collectionMethod,
                    'main_indicator' => $mainIndicator,
                    'is_priority' => $isPriority,
                    'data_utilization' => $dataUtilization,
                    'active_2026' => $active2026,
                    'latest_year' => $latestYear,
                    'planned_2027' => $planned2027,
                    'romantik_pengajuan' => $romantikDone,
                    'romantik_rekomendasi' => $romantikDone,
                    'romantik_komitmen' => $romantikDone,
                    'metadata_input' => $metadataDone,
                    'metadata_perinda' => $metadataDone,
                    'metadata_sirusa' => $metadataDone,
                    'metadata_url' => null,
                    'is_new_romantik' => $isNewRomantik,
                    'notes' => $notes,
                    'sort_order' => $sortOrder,
                ]);
            }
        } finally {
            fclose($handle);
        }
    }
}
