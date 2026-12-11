<?php

namespace Database\Seeders;

use App\Models\MacroIndicator;
use Illuminate\Database\Seeder;

class MacroIndicatorSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            [
                'code' => 'IPM',
                'value' => '69,60',
                'label' => 'Indeks Pembangunan Manusia',
                'note' => 'Kualitas Hidup',
                'period' => null,
                'source_url' => null,
                'tone' => 'success',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'code' => 'DEM',
                'value' => '206.786',
                'label' => 'Jumlah Penduduk (Jiwa)',
                'note' => 'Demografi Daerah',
                'period' => null,
                'source_url' => null,
                'tone' => 'brand',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'code' => 'KEM',
                'value' => '2,75%',
                'label' => 'Kemiskinan Terendah se-Babel',
                'note' => 'Kesejahteraan',
                'period' => null,
                'source_url' => null,
                'tone' => 'success',
                'sort_order' => 3,
                'is_active' => true,
            ],
            [
                'code' => 'TKR',
                'value' => '41,59%',
                'label' => 'Pekerja Sektor Pertanian',
                'note' => 'Lapangan Usaha',
                'period' => null,
                'source_url' => null,
                'tone' => 'brand',
                'sort_order' => 4,
                'is_active' => true,
            ],
        ];

        foreach ($defaults as $row) {
            MacroIndicator::updateOrCreate(
                ['code' => $row['code']],
                $row
            );
        }
    }
}
