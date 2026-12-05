<?php

namespace Database\Seeders;

use App\Models\Page;
use App\Models\Team;
use Illuminate\Database\Seeder;

class PageSeeder extends Seeder
{
    public function run(): void
    {
        $teams = Team::pluck('id', 'code');

        $pages = [
            [
                'code' => '01',
                'slug' => 'beranda',
                'title' => 'Beranda SMOFBAR',
                'subtitle' => 'Hero, Galeri, 4 Matriks, Struktur, 8 Potret, Sosmed',
                'team_code' => null,
                'in_more_menu' => false,
                'sort_order' => 1,
            ],
            [
                'code' => '02',
                'slug' => 'subbagian-umum',
                'title' => 'Subbagian Umum',
                'subtitle' => 'Persuratan, CKP, Materi Umum Administrasi, POK, E-Monev, Akuntansi & Apel',
                'team_code' => 'umum',
                'in_more_menu' => false,
                'sort_order' => 2,
            ],
            [
                'code' => '03',
                'slug' => 'manajemen-sdm',
                'title' => 'Manajemen SDM',
                'subtitle' => 'Monitoring SDM, KJK, Pegawai Teladan, Tenaga Ahli Daya, Evaluasi PPNPN & DB',
                'team_code' => 'sdm',
                'in_more_menu' => false,
                'sort_order' => 3,
            ],
            [
                'code' => '04',
                'slug' => 'statistik-sosial',
                'title' => 'Statistik Sosial',
                'subtitle' => 'Sakernas, Susenas, Podes, Kinerja & SP2020',
                'team_code' => 'sosial',
                'in_more_menu' => false,
                'sort_order' => 4,
            ],
            [
                'code' => '05',
                'slug' => 'statistik-produksi',
                'title' => 'Statistik Produksi',
                'subtitle' => 'Mega Menu 3 Pilar: Sumber Daya Hayati, Mineral & Konstruksi, Industri (35 Survei)',
                'team_code' => 'produksi',
                'in_more_menu' => false,
                'sort_order' => 5,
            ],
            [
                'code' => '06',
                'slug' => 'statistik-distribusi',
                'title' => 'Statistik Distribusi',
                'subtitle' => 'BRS Jadwal Piket, RAX-AL, 4 Survei Harga, VHTS, Sampel & Anggaran',
                'team_code' => 'distribusi',
                'in_more_menu' => true,
                'sort_order' => 6,
            ],
            [
                'code' => '07',
                'slug' => 'nerwilis',
                'title' => 'Nerwilis (Neraca Wilayah)',
                'subtitle' => '3 kanal utama, 8 tautan operasional, Chart Tarel & News',
                'team_code' => 'nerwilis',
                'in_more_menu' => true,
                'sort_order' => 7,
            ],
            [
                'code' => '08',
                'slug' => 'pti',
                'title' => 'PTI (Pengolahan & TI)',
                'subtitle' => 'Layanan IT, Diseminasi & Pelayanan, Pengolahan Survei & Peta, Tim SIS',
                'team_code' => 'pti',
                'in_more_menu' => true,
                'sort_order' => 8,
            ],
            [
                'code' => '09',
                'slug' => 'manajemen-lapangan-dan-mitra',
                'title' => 'Manajemen Lapangan & Mitra',
                'subtitle' => 'MITBAR 2026 embed, KEPKA 2026 & Penilaian Mitra',
                'team_code' => 'lapangan',
                'in_more_menu' => true,
                'sort_order' => 9,
            ],
            [
                'code' => '10',
                'slug' => 'pembinaan-sektoral',
                'title' => 'Pembinaan Statistik Sektoral',
                'subtitle' => 'Agenda 2026 (4 Series), 5 Modul PSS, Arsip Bimtek 2025 & Romantik',
                'team_code' => 'pss',
                'in_more_menu' => true,
                'sort_order' => 10,
            ],
            [
                'code' => '11',
                'slug' => 'reformasi-birokrasi',
                'title' => 'Reformasi Birokrasi & Monitoring ZI',
                'subtitle' => 'Monitoring ZI 2027, LKE, Bukti Dukung 6 Pilar (Pemenuhan & Reform), PresiZi & ZIAPP',
                'team_code' => 'rb',
                'in_more_menu' => true,
                'sort_order' => 11,
            ],
            [
                'code' => '12',
                'slug' => 'humas',
                'title' => 'Humas',
                'subtitle' => 'Portal kehumasan & kanal media sosial resmi',
                'team_code' => 'humas',
                'in_more_menu' => true,
                'sort_order' => 12,
            ],
            [
                'code' => '13',
                'slug' => 'analisis-evaluasi',
                'title' => 'Analisis Evaluasi SMOFBAR',
                'subtitle' => '5 variabel evaluasi, 2 grafik embed & Form CTA',
                'team_code' => 'evaluasi',
                'in_more_menu' => true,
                'sort_order' => 13,
            ],
        ];

        foreach ($pages as $item) {
            Page::updateOrCreate(
                ['code' => $item['code']],
                [
                    'slug' => $item['slug'],
                    'title' => $item['title'],
                    'subtitle' => $item['subtitle'],
                    'team_id' => $item['team_code'] ? ($teams[$item['team_code']] ?? null) : null,
                    'in_more_menu' => $item['in_more_menu'],
                    'is_active' => true,
                    'sort_order' => $item['sort_order'],
                ]
            );
        }
    }
}
