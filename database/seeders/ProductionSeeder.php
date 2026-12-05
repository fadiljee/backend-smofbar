<?php

namespace Database\Seeders;

use App\Models\ProductionPillar;
use App\Models\ProductionSurvey;
use Illuminate\Database\Seeder;

class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $pillars = [
            [
                'name' => 'Survei Sumber Daya Hayati',
                'sort_order' => 1,
                'surveys' => [
                    ['code' => 'KSA-PADI', 'name' => 'Pengambilan amatan Survei KSA Padi', 'url' => 'https://ksa.bps.go.id'],
                    ['code' => 'KSA-JAGUNG', 'name' => 'Pengambilan amatan Survei KSA Jagung', 'url' => 'https://ksa.bps.go.id'],
                    ['code' => 'SP-PALAWIJA', 'name' => 'SP - Palawija', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'SKB-BLN', 'name' => 'Survei Perusahaan Perkebunan (SKB) Bulanan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'SKB-THN', 'name' => 'Survei Perusahaan Perkebunan (SKB) Tahunan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'KOM-STRATEGIS', 'name' => 'Survei Komoditas Strategis Triwulanan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'UBINAN-PADI', 'name' => 'Survei Ubinan Padi', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'UBINAN-PLW', 'name' => 'Survei Ubinan Palawija', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'VIP-UTP', 'name' => 'Survei VIP-Horti UTP', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'VIP-UTL', 'name' => 'Survei VIP-Horti UTL', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'VN-HORTI', 'name' => 'Survei VN-Horti', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'LPTB', 'name' => 'Survei Laporan Pemotongan Ternak Bulanan (LPTB)', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'LTB-IKAN', 'name' => 'Survei Laporan Perusahaan Budidaya Ikan (LTB)', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'KEHUTANAN', 'name' => 'Survei Perusahaan Kehutanan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'PIT-IKAN', 'name' => 'Survei Pendaratan Ikan Tradisional (PIT)', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'KONV-KERING', 'name' => 'Survei Konversi Gabah Kering ke Beras (Kering)', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'KONV-GILING', 'name' => 'Survei Konversi Gabah Kering ke Beras (Giling)', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'SKP-PETANI', 'name' => 'Survei Kesejahteraan Petani', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'DPP-DUTL', 'name' => 'Updating DPP DUTL', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'SITASI', 'name' => 'Survei Pertanian Terintegrasi', 'url' => 'https://webentry.bps.go.id'],
                ],
            ],
            [
                'name' => 'Survei Sumber Daya Mineral dan Konstruksi',
                'sort_order' => 2,
                'surveys' => [
                    ['code' => 'DIR-PEK', 'name' => 'Updating Direktori Perusahaan Pertambangan dan Energi', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'LISTRIK', 'name' => 'Survei Perusahaan Listrik', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'CAPTIVE-PWR', 'name' => 'Survei Captive Power', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'KONSTRUKSI-TW', 'name' => 'Survei Perusahaan Konstruksi Triwulanan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'KONSTRUKSI-TH', 'name' => 'Survei Perusahaan Konstruksi Tahunan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'AIR-TW', 'name' => 'Survei Perusahaan Air Bersih Triwulanan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'AIR-TH', 'name' => 'Survei Perusahaan Air Bersih Tahunan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'TAMBANG-NONMIGAS', 'name' => 'Survei Perusahaan Pertambangan Non Migas', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'GALIAN-URT', 'name' => 'Survei Bahan Galian Usaha Rumah Tangga (URT)', 'url' => 'https://webentry.bps.go.id'],
                ],
            ],
            [
                'name' => 'Survei Industri',
                'sort_order' => 3,
                'surveys' => [
                    ['code' => 'STPIM', 'name' => 'Survei Tahunan Perusahaan Industri Manufaktur (STPIM)', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'IBS-TW', 'name' => 'Survei Industri Besar Sedang (IBS) Triwulanan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'IBS-TH', 'name' => 'Survei Industri Besar Sedang (IBS) Tahunan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'IMK-TW', 'name' => 'Survei Industri Mikro Kecil (IMK) Triwulanan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'IMK-TH', 'name' => 'Survei Industri Mikro Kecil (IMK) Tahunan', 'url' => 'https://webentry.bps.go.id'],
                    ['code' => 'UPD-DPA', 'name' => 'Updating Daftar Perusahaan Awal (DPA)', 'url' => 'https://webentry.bps.go.id'],
                ],
            ],
        ];

        foreach ($pillars as $pillarData) {
            $pillar = ProductionPillar::updateOrCreate(
                ['name' => $pillarData['name']],
                ['sort_order' => $pillarData['sort_order']]
            );

            foreach ($pillarData['surveys'] as $survey) {
                ProductionSurvey::updateOrCreate(
                    [
                        'production_pillar_id' => $pillar->id,
                        'code' => $survey['code'],
                    ],
                    [
                        'name' => $survey['name'],
                        'url' => $survey['url'],
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
