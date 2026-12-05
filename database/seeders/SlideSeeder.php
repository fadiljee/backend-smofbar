<?php

namespace Database\Seeders;

use App\Models\Slide;
use Illuminate\Database\Seeder;

class SlideSeeder extends Seeder
{
    public function run(): void
    {
        $slides = [
            // 8 Slide Potret Statistik Bangka Barat
            [
                'context' => 'potret',
                'title' => 'Potret Sensus Pertanian 2023 & Indikator Makro Daerah',
                'caption' => 'ST2023 | Mencatat Pertanian Indonesia: Kedaulatan Pangan & Kesejahteraan Petani. 6 Kecamatan & 64 Desa/Kelurahan di Kabupaten Bangka Barat.',
                'image_url' => '/assets/potret-01.webp',
                'sort_order' => 1,
            ],
            [
                'context' => 'potret',
                'title' => 'Profil Demografi & Piramida Penduduk Bangka Barat',
                'caption' => '206.786 Jiwa | Total Penduduk Kabupaten Bangka Barat dengan Rasio Jenis Kelamin 105,4 dan penduduk usia produktif 68,42%.',
                'image_url' => '/assets/potret-02.webp',
                'sort_order' => 2,
            ],
            [
                'context' => 'potret',
                'title' => 'Peningkatan Kualitas Pembangunan Manusia (IPM)',
                'caption' => '69,60 Poin | Kategori IPM Sedang Menuju Tinggi. UHH 71,24 Tahun, HLS 12,18 Tahun, RLS 8,15 Tahun.',
                'image_url' => '/assets/potret-03.webp',
                'sort_order' => 3,
            ],
            [
                'context' => 'potret',
                'title' => 'Tingkat Kemiskinan Terendah se-Kepulauan Bangka Belitung',
                'caption' => '2,75% | Persentase Penduduk Miskin Terendah di Provinsi Kepulauan Bangka Belitung (~5,81 ribu jiwa, P1: 0,34).',
                'image_url' => '/assets/potret-04.webp',
                'sort_order' => 4,
            ],
            [
                'context' => 'potret',
                'title' => 'Profil Angkatan Kerja & Penyerapan Tenaga Kerja (Sakernas)',
                'caption' => '41,59% | Proporsi Pekerja di Sektor Pertanian, Kehutanan, dan Perikanan. TPAK 69,85%, TPT 3,82%.',
                'image_url' => '/assets/potret-05.webp',
                'sort_order' => 5,
            ],
            [
                'context' => 'potret',
                'title' => 'Produk Domestik Regional Bruto (PDRB) Bangka Barat',
                'caption' => 'Rp 16,84 T | PDRB Atas Dasar Harga Berlaku (ADHB) Kabupaten Bangka Barat. Industri Pengolahan menyumbang >34% PDRB.',
                'image_url' => '/assets/potret-06.webp',
                'sort_order' => 6,
            ],
            [
                'context' => 'potret',
                'title' => 'Potret Usaha Pertanian & Petani Milenial Bangka Barat',
                'caption' => '31.420 UTP | Unit Usaha Pertanian Perorangan Tercatat pada Sensus Pertanian 2023. Didominasi subsektor perkebunan.',
                'image_url' => '/assets/potret-07.webp',
                'sort_order' => 7,
            ],
            [
                'context' => 'potret',
                'title' => 'Stabilisasi Harga Daerah & Pelayanan Statistik Terpadu (PST)',
                'caption' => '98,40% | Indeks Kepuasan Konsumen (IKK) Pelayanan Statistik Terpadu BPS Bangka Barat.',
                'image_url' => '/assets/potret-08.webp',
                'sort_order' => 8,
            ],

            // 4 Slide Dokumentasi Distribusi
            [
                'context' => 'distribusi_dokumentasi',
                'title' => 'Pencacahan Harga Komoditas Pangan di Pasar Tradisional Mentok',
                'caption' => 'Survei Harga Konsumen (SHK) | Pasar Mentok, Kab. Bangka Barat | Pemantauan langsung harga beras, cabai merah, bawang merah, dan ikan segar mingguan.',
                'image_url' => '/assets/distribusi-doc-01.webp',
                'sort_order' => 1,
            ],
            [
                'context' => 'distribusi_dokumentasi',
                'title' => 'Kunjungan & Supervisi Tingkat Penghunian Kamar Hotel (VHTS)',
                'caption' => 'Survei Jasa Akomodasi (VHTS) | Kecamatan Mentok & Kelapa | Verifikasi data tingkat hunian kamar dan rata-rata lama menginap tamu.',
                'image_url' => '/assets/distribusi-doc-02.webp',
                'sort_order' => 2,
            ],
            [
                'context' => 'distribusi_dokumentasi',
                'title' => 'Pengawasan Lapangan Harga Produsen Pertanian & Perdesaan',
                'caption' => 'Survei Harga Perdesaan (SHPed) | Kec. Simpang Teritip & Parittiga | Pendataan harga jual lada, kelapa sawit, dan hortikultura untuk NTP.',
                'image_url' => '/assets/distribusi-doc-03.webp',
                'sort_order' => 3,
            ],
            [
                'context' => 'distribusi_dokumentasi',
                'title' => 'Rapat Koordinasi Mingguan Tim Pengendalian Inflasi Daerah (TPID)',
                'caption' => 'Koordinasi Pengendalian Inflasi | Ruang Rapat & PST BPS Kab. Bangka Barat | Paparan perkembangan IPH dan evaluasi pasokan bahan pokok.',
                'image_url' => '/assets/distribusi-doc-04.webp',
                'sort_order' => 4,
            ],

            // 4 Slide Inflasi Distribusi
            [
                'context' => 'distribusi_inflasi',
                'title' => 'Perkembangan Indeks Harga Konsumen (IHK) & Inflasi Tahunan',
                'caption' => '2,14% (y-on-y) | Triwulan I, TA 2025 | Inflasi Year-on-Year terkendali di bawah sasaran nasional.',
                'image_url' => '/assets/distribusi-inflasi-01.webp',
                'sort_order' => 1,
            ],
            [
                'context' => 'distribusi_inflasi',
                'title' => 'Dinamika Harga Bulanan & Andil Kelompok Pengeluaran',
                'caption' => '0,18% (m-to-m) | Laporan Bulanan BRS Distribusi | Inflasi kelompok makanan, minuman & tembakau.',
                'image_url' => '/assets/distribusi-inflasi-02.webp',
                'sort_order' => 2,
            ],
            [
                'context' => 'distribusi_inflasi',
                'title' => 'Pemantauan Mingguan IPH & Komoditas Pangan Strategis TPID',
                'caption' => '-0,42% (IPH) | Monitoring Mingguan Pasar Mentok | Tren harga pangan pokok melandai.',
                'image_url' => '/assets/distribusi-inflasi-03.webp',
                'sort_order' => 3,
            ],
            [
                'context' => 'distribusi_inflasi',
                'title' => 'Indeks Harga yang Diterima & Dibayar Petani (SHPed)',
                'caption' => '112,45 | Potret Harga Perdesaan Bangka Barat | Indeks harga produsen komoditas lada putih Muntok & TBS kelapa sawit.',
                'image_url' => '/assets/distribusi-inflasi-04.webp',
                'sort_order' => 4,
            ],
        ];

        foreach ($slides as $slide) {
            Slide::updateOrCreate(
                [
                    'context' => $slide['context'],
                    'sort_order' => $slide['sort_order'],
                ],
                [
                    'title' => $slide['title'],
                    'caption' => $slide['caption'],
                    'image_url' => $slide['image_url'],
                    'is_active' => true,
                ]
            );
        }
    }
}
