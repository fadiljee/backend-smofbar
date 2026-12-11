<?php

namespace Database\Seeders;

use App\Models\NewsCategory;
use App\Models\Team;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $teams = [
            'umum' => 'Subbagian Umum',
            'sdm' => 'Manajemen SDM',
            'sosial' => 'Statistik Sosial',
            'produksi' => 'Statistik Produksi',
            'distribusi' => 'Statistik Distribusi',
            'nerwilis' => 'Nerwilis',
            'pti' => 'PTI (IPDS)',
            'lapangan' => 'Lapangan & Mitra',
            'pss' => 'Pembinaan Statistik Sektoral',
            'rb' => 'Reformasi Birokrasi & ZI',
            'humas' => 'Humas',
            'evaluasi' => 'Analisis Evaluasi',
        ];

        $i = 0;
        foreach ($teams as $code => $name) {
            Team::updateOrCreate(['code' => $code], ['name' => $name, 'sort_order' => ++$i]);
        }

        $categories = [
            'ekonomi' => 'Ekonomi',
            'pertambangan' => 'Pertambangan & Timah',
            'pertanian' => 'Pertanian & Perkebunan',
            'perikanan' => 'Perikanan',
            'pemerintahan' => 'Pemerintahan',
            'lingkungan' => 'Lingkungan',
            'umum' => 'Umum',
        ];

        foreach ($categories as $slug => $name) {
            NewsCategory::updateOrCreate(['slug' => $slug], ['name' => $name]);
        }

        if (! app()->runningUnitTests()) {
            $this->call(PortalContentSeeder::class);
            $this->call(MacroIndicatorSeeder::class);
        }
    }
}
