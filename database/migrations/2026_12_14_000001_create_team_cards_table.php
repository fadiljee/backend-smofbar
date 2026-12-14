<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('team_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->string('section', 60);
            $table->string('title', 150);
            $table->string('description', 400)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['team_id', 'section']);
            $table->index(['team_id', 'sort_order']);
        });

        $this->backfillDefaultCards();
    }

    public function down(): void
    {
        Schema::dropIfExists('team_cards');
    }

    private function backfillDefaultCards(): void
    {
        $defaultsByCode = [
            'umum' => [
                ['persuratan', 'Persuratan (SRIKANDI, SIMORAT)', 'Tata kelola naskah dinas & template surat.'],
                ['sk_kpa', 'Surat Keputusan (SK) KPA', 'Format, nomor, dan softfile SK KPA.'],
                ['ckp', 'Capaian Kinerja Pegawai (CKP)', 'Tautan unggah dan folder drive CKP.'],
                ['materi_umum', 'Materi Umum Administrasi', 'Pedoman administrasi, template SPJ, dan file lainnya.'],
                ['anggaran_emonev', 'DIPA, POK, Perawas RPD & E-Monev', 'POK, revisi POK, Perawas RPD, dan portal E-Monev.'],
                ['operasional', 'ATK, Arsip SEKAR, BOS, KiPApp & Drive Umum', 'Layanan operasional harian Subbagian Umum.'],
                ['akuntansi', 'Akuntansi & Perbendaharaan', 'E-Calk LK, SAKTI, Gaji Pegawai, dan SIMPONI.'],
                ['spj', 'Rekap Kelengkapan SPJ', 'Pratinjau dokumen kekurangan kelengkapan SPJ.'],
                ['apel', 'Kelengkapan Pelaksanaan Apel', 'Softcopy susunan acara dan kelengkapan apel.'],
            ],
            'sdm' => [
                ['akses_cepat', 'Database Pegawai, Mitra & Evaluasi PPNPN', 'Akses cepat direktori pegawai, mitra, dan form PPNPN.'],
                ['tenaga_ahli_daya', 'Manajemen Tenaga Ahli Daya', 'DB ahli daya, laporan harian, evaluasi kinerja, dan perjanjian kinerja.'],
                ['monitoring', 'Struktur Tim, Monitoring Admin & Disiplin KJK', 'Embed spreadsheet struktur tim, administrasi SDM, dan KJK.'],
                ['pegawai_teladan', 'Pegawai Teladan Triwulanan', 'Input penilaian tim penilai & dashboard pegawai terbaik.'],
            ],
            'sosial' => [
                ['survei_utama', 'Survei Utama (Sakernas, Susenas, Podes)', 'Monitoring dan drive dokumentasi survei utama.'],
                ['kinerja_sp2020', 'Kinerja, Nomor Surat & SP2020', 'Monitoring kinerja sosial, nomor surat, dan dashboard SP2020.'],
            ],
            'produksi' => [
                ['tautan_produksi', 'Tautan Operasional Produksi', 'Dokumen kerja, jadwal survei, dan referensi tim Statistik Produksi.'],
            ],
            'distribusi' => [
                ['brs', 'Berita Rilis Statistik (BRS)', 'Jadwal piket petugas BRS.'],
                ['harga', 'Survei Harga (RAX-AL, SHP, SHPed, SHK, SHPB)', 'Akses monitoring 4 survei harga dan RAX-AL.'],
                ['pariwisata', 'Jasa Akomodasi (VHTS)', 'Survei tingkat penghunian kamar hotel.'],
                ['operasional', 'Sampel & Anggaran Distribusi', 'Alokasi sampel dan anggaran fungsi Distribusi.'],
            ],
            'nerwilis' => [
                ['kanal_utama', 'Kanal Utama Nerwilis', 'Neraca Produksi, Neraca Pengeluaran, dan Analisis Lintas Sektor.'],
                ['operasional', 'Tautan Operasional Nerwilis', 'Target & realisasi, fenomena PDRB, dokumentasi, dan snapshot.'],
            ],
            'pti' => [
                ['layanan_it', 'Layanan IT & Jaringan', 'Perangkat IT, Mania, SSO, VPN, dan Helpdesk Tim SIS.'],
                ['diseminasi', 'Diseminasi & Pelayanan (PST)', 'All in 1 PST dan Pestara.'],
                ['dda_kcda', 'Kelola DDA, KCDA & SIMDASI', 'Ruang kerja DDA, KCDA, dan SIMDASI.'],
                ['pengelolaan_web', 'Pengelolaan Website & PPID', 'Backend website, PPID, dan portal publikasi.'],
                ['pekppp', 'PEKPPP', 'Dokumen kerja dan evaluasi pelayanan publik.'],
                ['pengolahan_survei', 'Pengolahan Survei', 'Monitoring entri, Fasih-SM, Web Monitoring, dan IPD.'],
                ['pengolahan_peta', 'Pengolahan Peta (FRS & GS)', 'Web FRS, Web GS, dan cek lokasi.'],
            ],
            'lapangan' => [
                ['mitbar', 'MITBAR 2026', 'Rekap & alokasi mitra lapangan MITBAR 2026.'],
                ['database_mitra', 'Database KEPKA & Penilaian Mitra', 'Database mitra KEPKA 2026 dan penilaian kinerja.'],
            ],
            'pss' => [
                ['web_pss', 'Web PSS', 'Tautan utama portal Web Pembinaan Statistik Sektoral.'],
                ['kumpulan_spk', 'Kumpulan SPK', 'Kumpulan dokumen SPK untuk OPD.'],
                ['kumpulan_link', 'Kumpulan Link', 'Kumpulan tautan berkas dan pendukung PSS.'],
                ['romantik_metadata_spesial', 'Romantik, Metadata & Spesial', 'Romantik (Eksternal & Admin), Metadata (Web INDAH), dan Spesial (Web Spesial).'],
                ['kegiatan_pembinaan', 'Kegiatan Pembinaan', 'Spreadsheet rancangan pembinaan statistik sektoral.'],
                ['aliran_data', 'Aliran Data', 'Lembar Kerja (LK) aliran data sektoral.'],
                ['epss', 'EPSS (Evaluasi Pembinaan Statistik Sektoral)', 'Materi, LK Pengerjaan, SIMBATIK, Folder Kerja, dan Web EPSS Eksternal.'],
            ],
            'rb' => [
                ['zi_tahun_berjalan', 'ZI (Tahun Berjalan)', 'Tautan utama Monitoring Zona Integritas tahun berjalan.'],
                ['arsip_zi', 'Arsip ZI', 'Folder Tahun 2024, LK Monitoring 2024, Folder Tahun 2025, dan LK Monitoring 2025.'],
            ],
            'humas' => [
                ['portal', 'Portal Humas (Sipalink)', 'Pusat tautan kehumasan BPS Kab. Bangka Barat.'],
                ['sosmed', 'Media Sosial Resmi', 'Instagram, YouTube, dan Facebook resmi satker.'],
            ],
            'evaluasi' => [
                ['skd', 'Dashboard SKD', 'Tautan dashboard Survei Kebutuhan Data BPS.'],
            ],
        ];

        $now = now();
        $teams = DB::table('teams')->get(['id', 'code']);

        foreach ($teams as $team) {
            $order = 1;
            $seen = [];

            foreach ($defaultsByCode[$team->code] ?? [] as [$section, $title, $desc]) {
                DB::table('team_cards')->insertOrIgnore([
                    'team_id' => $team->id,
                    'section' => $section,
                    'title' => $title,
                    'description' => $desc,
                    'sort_order' => $order++,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $seen[$section] = true;
            }

            // Backfill any extra custom sections that already exist in links
            $linkSections = DB::table('links')
                ->where('team_id', $team->id)
                ->where('section', '!=', 'home_matriks')
                ->distinct()
                ->pluck('section');

            foreach ($linkSections as $sec) {
                if (isset($seen[$sec])) {
                    continue;
                }
                DB::table('team_cards')->insertOrIgnore([
                    'team_id' => $team->id,
                    'section' => $sec,
                    'title' => Str::headline(str_replace('_', ' ', $sec)),
                    'description' => null,
                    'sort_order' => $order++,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
};
