<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // 1. Seed 3 foto pilar Statistik Produksi ke tabel slides agar bisa CRUD di Panel Admin
        $productionSlides = [
            [
                'context' => 'produksi_hayati',
                'title' => 'Pengolahan Data Tanaman Pangan & Peternakan',
                'caption' => 'Pilar Hayati, Pangan & Perairan — Statistik Produksi BPS Kab. Bangka Barat',
                'image_url' => '/images/produksi/pilar-hayati.jpg',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'context' => 'produksi_mineral',
                'title' => 'Koordinasi Survei Pertambangan & Konstruksi',
                'caption' => 'Pilar Mineral, Konstruksi & Energi — Statistik Produksi BPS Kab. Bangka Barat',
                'image_url' => '/images/produksi/pilar-mineral-konstruksi.jpg',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'context' => 'produksi_industri',
                'title' => 'Pelatihan Petugas Survei Industri Manufaktur',
                'caption' => 'Pilar Industri Manufaktur (IBS & IMK) — Statistik Produksi BPS Kab. Bangka Barat',
                'image_url' => '/images/produksi/pilar-industri.jpg',
                'sort_order' => 1,
                'is_active' => true,
            ],
        ];

        foreach ($productionSlides as $slide) {
            $exists = DB::table('slides')
                ->where('context', $slide['context'])
                ->exists();
            if (! $exists) {
                DB::table('slides')->insert(array_merge($slide, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        // Helper seed link idempoten + team_card jika belum ada
        $seedLinks = [
            // Lapangan & Mitra
            [
                'team_code' => 'lapangan',
                'page_slug' => 'manajemen-lapangan-dan-mitra',
                'section' => 'database_mitra',
                'card_title' => 'Database Mitra & Penilaian',
                'links' => [
                    [
                        'title' => 'Database Mitra KEPKA 2026',
                        'url' => 'https://docs.google.com/spreadsheets/d/15t9MCYsaYiFdshz1qSRFgyuGXAGAf93mN3Hoqe5NHoE/edit?gid=0#gid=0',
                        'description' => 'Rekapitulasi database mitra statistik KEPKA 2026',
                    ],
                    [
                        'title' => 'Penilaian Kinerja Mitra',
                        'url' => 'https://docs.google.com/spreadsheets/d/1D72OdyrJknI2kpoC1MMsMoHDHV5LG_prE4Mc3wnAbrM/edit?usp=sharing',
                        'description' => 'Formulir & rekap penilaian kinerja mitra lapangan',
                    ],
                ],
            ],
            // Statistik Distribusi: tombol Folder Drive & BRS Inflasi
            [
                'team_code' => 'distribusi',
                'page_slug' => 'statistik-distribusi',
                'section' => 'dokumentasi_distribusi',
                'card_title' => 'Tautan Dokumentasi & BRS Inflasi',
                'links' => [
                    [
                        'title' => 'Folder Drive Dokumentasi Distribusi',
                        'url' => 'https://drive.google.com/',
                        'description' => 'Arsip Google Drive dokumentasi kegiatan lapangan Distribusi',
                    ],
                    [
                        'title' => 'Data BRS Inflasi',
                        'url' => 'https://bangkabaratkab.bps.go.id',
                        'description' => 'Portal Berita Resmi Statistik Inflasi BPS Kab. Bangka Barat',
                    ],
                ],
            ],
            // PTI: Database Perangkat IT & Pengolahan Peta
            [
                'team_code' => 'pti',
                'page_slug' => 'pti',
                'section' => 'perangkat_it',
                'card_title' => 'Database Perangkat IT',
                'links' => [
                    [
                        'title' => 'Database Perangkat IT',
                        'url' => 'https://docs.google.com/spreadsheets/',
                        'description' => 'Spreadsheet inventarisasi dan pemeliharaan perangkat IT kantor',
                    ],
                ],
            ],
            [
                'team_code' => 'pti',
                'page_slug' => 'pti',
                'section' => 'pengolahan_peta',
                'card_title' => 'Pengolahan Peta (Link Site)',
                'links' => [
                    [
                        'title' => 'Pengolahan Peta',
                        'url' => 'https://bangkabaratkab.bps.go.id/',
                        'description' => 'Portal Google Site panduan, alat bantu & dokumentasi pengolahan peta wilkerstat',
                    ],
                ],
            ],
        ];

        foreach ($seedLinks as $group) {
            $teamId = DB::table('teams')->where('code', $group['team_code'])->value('id');
            $pageId = DB::table('pages')->where('slug', $group['page_slug'])->value('id');
            if (! $teamId || ! $pageId) {
                continue;
            }

            // Pastikan team_cards punya entry untuk section ini
            $cardExists = DB::table('team_cards')
                ->where('team_id', $teamId)
                ->where('section', $group['section'])
                ->exists();
            if (! $cardExists) {
                $maxOrder = (int) DB::table('team_cards')->where('team_id', $teamId)->max('sort_order');
                DB::table('team_cards')->insert([
                    'team_id' => $teamId,
                    'section' => $group['section'],
                    'title' => $group['card_title'],
                    'description' => null,
                    'sort_order' => $maxOrder + 1,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $existingInSection = DB::table('links')
                ->where('team_id', $teamId)
                ->where('section', $group['section'])
                ->count();

            if ($existingInSection === 0) {
                foreach ($group['links'] as $idx => $link) {
                    DB::table('links')->insert([
                        'team_id' => $teamId,
                        'section' => $group['section'],
                        'title' => $link['title'],
                        'url' => $link['url'],
                        'description' => $link['description'],
                        'badge' => null,
                        'sort_order' => $idx + 1,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('slides')
            ->whereIn('context', ['produksi_hayati', 'produksi_mineral', 'produksi_industri'])
            ->whereIn('image_url', [
                '/images/produksi/pilar-hayati.jpg',
                '/images/produksi/pilar-mineral-konstruksi.jpg',
                '/images/produksi/pilar-industri.jpg',
            ])
            ->delete();
    }
};
