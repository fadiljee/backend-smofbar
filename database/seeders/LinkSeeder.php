<?php

namespace Database\Seeders;

use App\Models\Link;
use App\Models\Team;
use Illuminate\Database\Seeder;

class LinkSeeder extends Seeder
{
    public function run(): void
    {
        $teams = Team::pluck('id', 'code');

        $linksByTeam = [
            'umum' => [
                // Seksi 01-03: Persuratan & SK KPA
                ['section' => 'persuratan', 'title' => 'KLIK DISINI UNTUK AKSES SRIKANDI', 'url' => 'http://srikandi.arsip.go.id', 'badge' => 'UTAMA'],
                ['section' => 'persuratan', 'title' => 'SIMORAT 2025', 'url' => '#simorat-2025', 'badge' => 'AKTIF'],
                ['section' => 'persuratan', 'title' => '2024 - Template Surat Terbaru', 'url' => '#template-surat-2024'],
                ['section' => 'persuratan', 'title' => '2024 - Username dan Password SRIKANDI', 'url' => '#akun-srikandi'],
                ['section' => 'sk_kpa', 'title' => '2024 - Format SK', 'url' => '#format-sk'],
                ['section' => 'sk_kpa', 'title' => '2024 - Nomor SK', 'url' => '#nomor-sk'],
                ['section' => 'sk_kpa', 'title' => '2024 - Softfile SK', 'url' => '#softfile-sk'],
                // Seksi 04: CKP
                ['section' => 'ckp', 'title' => 'Upload CKP', 'description' => 'Tautan Folder Drive: Capaian Kinerja Pegawai (CKP)', 'url' => '#upload-ckp'],
                // Materi Umum Administrasi
                ['section' => 'materi_umum', 'title' => 'Pedoman Administrasi', 'description' => 'Referensi pedoman administrasi umum', 'url' => '#pedoman-administrasi'],
                ['section' => 'materi_umum', 'title' => 'Template SPJ', 'description' => 'Template kelengkapan surat pertanggungjawaban', 'url' => '#template-spj'],
                ['section' => 'materi_umum', 'title' => 'File Lainnya', 'description' => 'Berkas pendukung administrasi umum', 'url' => '#file-lainnya'],
                // Seksi 05: DIPA, POK & E-Monev
                ['section' => 'anggaran_emonev', 'title' => '2024 - Download POK', 'url' => '#download-pok'],
                ['section' => 'anggaran_emonev', 'title' => '2024 - Revisi POK 04.02', 'url' => '#revisi-pok'],
                ['section' => 'anggaran_emonev', 'title' => 'Perawas RPD', 'url' => '#perawas-rpd'],
                ['section' => 'anggaran_emonev', 'title' => 'E-Monev BPS', 'url' => '#emonev-bps'],
                ['section' => 'anggaran_emonev', 'title' => 'E-Monev Menpan RB', 'url' => '#emonev-menpan'],
                ['section' => 'anggaran_emonev', 'title' => 'E-Monev Bappenas', 'url' => '#emonev-bappenas'],
                ['section' => 'anggaran_emonev', 'title' => 'E-Monev Kemenkeu', 'url' => '#emonev-kemenkeu'],
                // Seksi 06-07: ATK, SEKAR, BOS, KiPApp & Drive
                ['section' => 'operasional', 'title' => 'Form Pengambilan ATK', 'url' => '#form-atk'],
                ['section' => 'operasional', 'title' => 'Pengarsipan (SEKAR)', 'url' => '#sekar'],
                ['section' => 'operasional', 'title' => 'BOS (BackOffice Selindo)', 'url' => '#bos'],
                ['section' => 'operasional', 'title' => 'Materi BOS', 'url' => '#materi-bos'],
                ['section' => 'operasional', 'title' => 'KIP App (CKP & SKP Online)', 'url' => '#kipapp'],
                ['section' => 'operasional', 'title' => 'Drive khusus Umum', 'url' => '#drive-umum'],
                // Seksi 08: Akuntansi & Perbendaharaan (4 Aplikasi)
                ['section' => 'akuntansi', 'title' => 'E-Calk LK', 'url' => '#ecalk-lk'],
                ['section' => 'akuntansi', 'title' => 'SAKTI', 'url' => 'https://sakti.kemenkeu.go.id/', 'badge' => 'KEMENKEU'],
                ['section' => 'akuntansi', 'title' => 'GAJI PEGAWAI', 'url' => '#gaji-pegawai'],
                ['section' => 'akuntansi', 'title' => 'SIMPONI', 'url' => '#simponi'],
                // Seksi 09-11: SPJ & Kelengkapan Apel
                ['section' => 'spj', 'title' => 'Pratinjau Dokumen Rekap SPJ 2022', 'url' => 'https://drive.google.com/file/d/1w5aj60_j_OZaZvLDmDB2wkyPMDsSp25R/preview'],
                ['section' => 'apel', 'title' => 'Folder Kelengkapan Pelaksanaan Apel', 'description' => 'Susunan Acara, Pancasila, UUD 45, Core Value ASN, Panca Prasetya Korpri, Visi Misi BPS, Doa', 'url' => '#kelengkapan-apel'],
            ],

            'sdm' => [
                ['section' => 'akses_cepat', 'title' => 'Database Pegawai', 'url' => 'https://docs.google.com/spreadsheets/d/1ZhZBNB4kKd0xv_wTXqXKJJnERzVnF1VlIcmq8YLcuEI/htmlembed'],
                ['section' => 'akses_cepat', 'title' => 'Database Mitra', 'url' => 'https://docs.google.com/spreadsheets/d/15t9MCYsaYiFdshz1qSRFgyuGXAGAf93mN3Hoqe5NHoE/edit?gid=0#gid=0'],
                ['section' => 'akses_cepat', 'title' => 'Form Evaluasi PPNPN', 'url' => '#form-evaluasi-ppnpn'],
                ['section' => 'tenaga_ahli_daya', 'title' => 'DB Tenaga Ahli Daya', 'url' => '#db-tenaga-ahli-daya'],
                ['section' => 'tenaga_ahli_daya', 'title' => 'Laporan Harian Ahli Daya', 'url' => '#laporan-harian-ahli-daya'],
                ['section' => 'tenaga_ahli_daya', 'title' => 'Evaluasi Kinerja Ahli Daya', 'url' => '#evaluasi-kinerja-ahli-daya'],
                ['section' => 'tenaga_ahli_daya', 'title' => 'Dokumen Perjanjian Kinerja', 'url' => '#dokumen-perjanjian-kinerja'],
                ['section' => 'monitoring', 'title' => 'Struktur Tim Kerja Tahun 2025', 'url' => 'https://docs.google.com/spreadsheets/d/1anoM3zQ1JOQMz-zfN9XDYqt7SjqlK-Zfo6oreMeI4rU/htmlembed?gid=0'],
                ['section' => 'monitoring', 'title' => 'Monitoring Administrasi SDM', 'url' => 'https://docs.google.com/spreadsheets/d/1GdQIuznVJN1viOiMlyTSzJ3TXoqEqQdKKJT2__GlzxU/htmlembed'],
                ['section' => 'monitoring', 'title' => 'Disiplin Pegawai [KJK]', 'url' => 'https://docs.google.com/spreadsheets/d/1ahspkaq376_5z50D4gxNqwzOT_MIGQAexYWZYnL0MBg/htmlembed'],
                ['section' => 'pegawai_teladan', 'title' => 'Input Penilaian Pegawai (Khusus Tim Penilai)', 'url' => 'https://docs.google.com/spreadsheets/d/1MCszK9z_u2BQHaU_DE_7-8PvnQUiKTtPiHZ1twceeKU/edit?usp=sharing'],
                ['section' => 'pegawai_teladan', 'title' => 'Link Dashboard Penilaian Pegawai Terbaik', 'url' => 'http://s.bps.go.id/penilaianpegawai_1903'],
            ],

            'sosial' => [
                ['section' => 'survei_utama', 'title' => 'Monitoring Sakernas', 'description' => 'Survei Angkatan Kerja Nasional', 'url' => 'https://webmonitoring.bps.go.id/sak/site/index', 'badge' => 'SAKERNAS'],
                ['section' => 'survei_utama', 'title' => 'Dokumentasi Kegiatan (Drive Sakernas)', 'url' => '#drive-sakernas'],
                ['section' => 'survei_utama', 'title' => 'Monitoring Susenas', 'description' => 'Survei Ekonomi Sosial Nasional', 'url' => 'https://webmonitoring.bps.go.id/sen/site/index', 'badge' => 'SUSENAS'],
                ['section' => 'survei_utama', 'title' => 'Dokumentasi Kegiatan (Drive Susenas)', 'url' => '#drive-susenas'],
                ['section' => 'survei_utama', 'title' => 'Dokumentasi Kegiatan (Drive Podes)', 'description' => 'Survei Potensi Desa', 'url' => '#drive-podes', 'badge' => 'PODES'],
                ['section' => 'kinerja_sp2020', 'title' => 'Monitoring Kegiatan Statistik Sosial', 'url' => 'https://webmonitoring.bps.go.id'],
                ['section' => 'kinerja_sp2020', 'title' => 'Link Nomor Surat Statistik Sosial', 'url' => '#nomor-surat-sosial'],
                ['section' => 'kinerja_sp2020', 'title' => 'Dashboard Sensus Penduduk 2020', 'url' => 'https://sensus.bps.go.id/main/index/sp2020', 'badge' => 'SP2020'],
            ],

            'distribusi' => [
                ['section' => 'brs', 'title' => 'Jadwal Piket Petugas BRS', 'url' => '#jadwal-piket-brs', 'badge' => 'BRS'],
                ['section' => 'harga', 'title' => 'RAX-AL Distribusi', 'url' => '#rax-al'],
                ['section' => 'harga', 'title' => 'Survei Harga Produsen (SHP)', 'url' => 'https://webmonitoring.bps.go.id', 'badge' => 'SHP'],
                ['section' => 'harga', 'title' => 'Survei Harga Perdesaan (SHPed)', 'url' => 'https://webmonitoring.bps.go.id', 'badge' => 'SHPED'],
                ['section' => 'harga', 'title' => 'Survei Harga Konsumen (SHK)', 'url' => 'https://webmonitoring.bps.go.id', 'badge' => 'SHK'],
                ['section' => 'harga', 'title' => 'Survei Harga Perdagangan Besar (SHPB)', 'url' => 'https://webmonitoring.bps.go.id', 'badge' => 'SHPB'],
                ['section' => 'pariwisata', 'title' => 'Survei Jasa Akomodasi (VHTS)', 'url' => 'https://webmonitoring.bps.go.id', 'badge' => 'VHTS'],
                ['section' => 'operasional', 'title' => 'Sampel & Anggaran Distribusi', 'url' => '#sampel-anggaran-distribusi'],
            ],

            'nerwilis' => [
                ['section' => 'kanal_utama', 'title' => 'Neraca Produksi (Google Forms)', 'url' => '#neraca-produksi'],
                ['section' => 'kanal_utama', 'title' => 'Neraca Pengeluaran (Google Forms)', 'url' => '#neraca-pengeluaran'],
                ['section' => 'kanal_utama', 'title' => 'Analisis Statistik Lintas Sektor', 'url' => '#analisis-lintas-sektor'],
                ['section' => 'operasional', 'title' => 'Target dan Realisasi Pelaksanaan Survei 2023', 'url' => '#tarel-2023'],
                ['section' => 'operasional', 'title' => '1903 Nerwilis: Target, Realisasi, dan Alokasi Sampel', 'url' => '#nerwilis-tarel'],
                ['section' => 'operasional', 'title' => 'Fenomena PDRB', 'url' => '#fenomena-pdrb'],
                ['section' => 'operasional', 'title' => 'Dokumentasi Kegiatan Nerwilis', 'url' => '#dokumentasi-nerwilis'],
                ['section' => 'operasional', 'title' => 'Pengelolaan Mitra Nerwilis', 'url' => '#mitra-nerwilis'],
                ['section' => 'operasional', 'title' => 'Nomor Surat Nerwilis 1903', 'url' => '#nomor-surat-nerwilis'],
                ['section' => 'operasional', 'title' => 'Snapshot Perekonomian', 'url' => '#snapshot-perekonomian'],
                ['section' => 'operasional', 'title' => 'Hasil Rapat, Workshop, Seminar, dsb', 'url' => '#hasil-rapat-nerwilis'],
            ],

            'pti' => [
                ['section' => 'layanan_it', 'title' => 'Database Perangkat IT', 'url' => 'https://docs.google.com/spreadsheets/', 'badge' => 'SHEETS'],
                ['section' => 'layanan_it', 'title' => 'Web Mania BPS', 'url' => 'https://mania.bps.go.id/', 'badge' => 'WEB'],
                ['section' => 'layanan_it', 'title' => 'SSO BPS', 'url' => 'https://sso.bps.go.id/', 'badge' => 'SSO'],
                ['section' => 'layanan_it', 'title' => 'VPN BPS', 'url' => 'https://vpn.bps.go.id/', 'badge' => 'VPN'],
                ['section' => 'layanan_it', 'title' => 'Kumpulan Link IT', 'url' => 'https://drive.google.com/', 'badge' => 'DRIVE'],
                ['section' => 'layanan_it', 'title' => 'Tim SIS Helpdesk', 'url' => 'https://docs.google.com/forms/', 'badge' => 'FORM'],
                ['section' => 'diseminasi', 'title' => 'All in 1 PST', 'description' => 'Portal terpadu layanan Pelayanan Statistik Terpadu (PST)', 'url' => 'https://sites.google.com/', 'badge' => 'LINK SITE'],
                ['section' => 'diseminasi', 'title' => 'Pestara', 'description' => 'Kanal diseminasi informasi statistik daerah', 'url' => 'https://bangkabaratkab.bps.go.id/', 'badge' => 'LINK WEB'],
                ['section' => 'dda_kcda', 'title' => 'Link Kerja DDA', 'description' => 'Ruang kerja Daerah Dalam Angka', 'url' => 'https://drive.google.com/', 'badge' => 'LINK'],
                ['section' => 'dda_kcda', 'title' => 'Link Kerja KCDA', 'description' => 'Kompilasi tabel Kecamatan Dalam Angka', 'url' => 'https://drive.google.com/', 'badge' => 'LINK'],
                ['section' => 'dda_kcda', 'title' => 'Link SIMDASI', 'description' => 'Sistem Informasi Manajemen Data Statistik Terintegrasi', 'url' => 'https://simdasi.bps.go.id/', 'badge' => 'WEB'],
                ['section' => 'pengelolaan_web', 'title' => 'Backend Website', 'url' => 'https://bangkabaratkab.bps.go.id/', 'badge' => 'WEB'],
                ['section' => 'pengelolaan_web', 'title' => 'Backend PPID', 'url' => 'https://ppid.bps.go.id/', 'badge' => 'WEB'],
                ['section' => 'pengelolaan_web', 'title' => 'Portal Publikasi', 'url' => 'https://bangkabaratkab.bps.go.id/publication', 'badge' => 'WEB'],
                ['section' => 'pekppp', 'title' => 'Link Kerja PEKPPP', 'url' => 'https://drive.google.com/', 'badge' => 'LINK'],
                ['section' => 'pengolahan_survei', 'title' => 'Monitoring Entri Dokumen', 'url' => 'https://drive.google.com/', 'badge' => 'LINK DRIVE'],
                ['section' => 'pengolahan_survei', 'title' => 'Fasih-SM', 'url' => 'https://fasih-sm.bps.go.id/', 'badge' => 'LINK WEB'],
                ['section' => 'pengolahan_survei', 'title' => 'Web Monitoring', 'url' => 'https://webmonitoring.bps.go.id/', 'badge' => 'LINK WEB'],
                ['section' => 'pengolahan_survei', 'title' => 'Web IPD Babel', 'url' => 'https://babel.bps.go.id/', 'badge' => 'LINK WEB'],
                ['section' => 'pengolahan_peta', 'title' => 'Web FRS', 'url' => 'https://frs.bps.go.id/', 'badge' => 'LINK WEB'],
                ['section' => 'pengolahan_peta', 'title' => 'Web GS', 'url' => 'https://gs.bps.go.id/', 'badge' => 'LINK WEB'],
                ['section' => 'pengolahan_peta', 'title' => 'Cek Lokasi', 'url' => 'https://maps.google.com/', 'badge' => 'LINK WEB'],
            ],

            'lapangan' => [
                ['section' => 'mitbar', 'title' => 'Rekap & Alokasi Mitra Lapangan MITBAR 2026', 'url' => 'https://docs.google.com/spreadsheets/d/1AEcHZSUFOOfeG_SlU8hdLgjarFKoYbY0RSDKZWn0D0k/htmlembed?gid=2074527879', 'badge' => 'MITBAR 2026'],
                ['section' => 'database_mitra', 'title' => 'Database Mitra KEPKA 2026', 'url' => 'https://docs.google.com/spreadsheets/d/15t9MCYsaYiFdshz1qSRFgyuGXAGAf93mN3Hoqe5NHoE/edit?gid=0#gid=0'],
                ['section' => 'database_mitra', 'title' => 'Penilaian Kinerja Mitra', 'url' => 'https://docs.google.com/spreadsheets/d/1D72OdyrJknI2kpoC1MMsMoHDHV5LG_prE4Mc3wnAbrM/edit?usp=sharing'],
            ],

            'pss' => [
                ['section' => 'portal', 'title' => 'Portal Pembinaan Statistik Sektoral (Canva Site)', 'url' => 'https://pssbabar.my.canva.site/', 'badge' => 'PORTAL'],
                ['section' => 'berkas_2026', 'title' => 'Biodata Peserta Pembinaan Statistik Sektoral 2026', 'description' => 'Formulir pendataan identitas peserta TA 2026', 'url' => 'https://docs.google.com/forms/d/e/1FAIpQLSdSskmMt2EX0SRxXGFlC-yXwuLKvE3mVS7ZQGKIA4USD_uJng/viewform?usp=dialog', 'badge' => 'FORM'],
                ['section' => 'berkas_2026', 'title' => 'Identifikasi Kegiatan Statistik', 'description' => 'Formulir inventarisasi kegiatan statistik sektoral OPD', 'url' => 'https://docs.google.com/forms/d/e/1FAIpQLScPpihz_6q6hqsBkRstCYm3IdLwfYR3mmIzAsZXCdPeewoO0A/viewform?usp=sharing&ouid=112377012859533092308', 'badge' => 'FORM'],
                ['section' => 'berkas_2026', 'title' => 'Upload Surat Tugas', 'description' => 'Folder unggah surat tugas peserta pembinaan', 'url' => 'https://drive.google.com/drive/folders/14GQMNt5480qQh3x5o7xcLiuOAyVH7zZx?usp=share_link', 'badge' => 'DRIVE'],
                ['section' => 'berkas_2026', 'title' => 'Proses Bisnis Statistik', 'description' => 'Folder referensi tahapan GSBPM', 'url' => 'https://drive.google.com/drive/folders/1qmFEAkJKfK4FgpjczqPq_Bmx6lmnQ7gu?usp=sharing', 'badge' => 'DRIVE'],
                ['section' => 'romantik', 'title' => 'Portal Romantik BPS', 'url' => 'https://romantik.web.bps.go.id', 'badge' => 'WEB'],
                ['section' => 'romantik', 'title' => 'Materi Romantik & Rekomendasi Statistik', 'url' => 'https://drive.google.com/file/d/1xlPEip-ID3TqK6T1hQHCq8mYse7YDU9L/view?usp=sharing', 'badge' => 'PDF'],
            ],

            'rb' => [
                ['section' => 'portal', 'title' => 'Portal Monitoring ZI Bangka Barat', 'url' => 'https://pssbabar.my.canva.site/monitoringzi', 'badge' => 'PORTAL'],
                ['section' => 'dokumen_inti', 'title' => 'LKE 2027 - Bangka Barat', 'description' => 'Lembar Kerja Evaluasi & monitoring internal ZI 2027', 'url' => 'https://docs.google.com/spreadsheets/d/1PYsyKbvRmiFtxaJaNHmXRC0a-VGsbM57FJCK-CCTVnQ/edit?usp=sharing', 'badge' => 'LKE 2027'],
                ['section' => 'dokumen_inti', 'title' => 'Drive Bukti Dukung 2027', 'description' => 'Folder induk penyimpanan bukti dukung ZI TA 2027', 'url' => 'https://drive.google.com/drive/u/0/folders/1uaH8zfL3yycQA-owkPgbm40se0r5W7L-', 'badge' => 'DRIVE'],
                ['section' => 'dokumen_inti', 'title' => 'Pedoman Pemetaan, Size & Jenis Bukti Dukung ZI', 'url' => 'https://docs.google.com/spreadsheets/d/1jB6wH-oEeP3n5Wza_f8wRlvEiDQjZtMFbm2QPsiLfsI/edit?gid=949887826#gid=949887826', 'badge' => 'ZIAPP'],
                ['section' => 'dokumen_inti', 'title' => 'Materi Rapat Persiapan ZI 2027', 'url' => 'https://drive.google.com/drive/folders/1PdEw7sdPZXWGQusskx48ussc3kSYioAO?usp=sharing', 'badge' => 'DRIVE'],
                ['section' => 'arsip_2026', 'title' => 'Link Site Provinsi 2026', 'url' => 'https://bpsbabel.my.canva.site/zibabel2026', 'badge' => '2026'],
                ['section' => 'arsip_2026', 'title' => 'Drive Bukti Dukung Provinsi 2026', 'url' => 'https://drive.google.com/drive/folders/1h6O_QR7QPQiJVUIwgufq5oKYJF6oWvEh', 'badge' => '2026'],
                ['section' => 'arsip_2026', 'title' => 'LKE ZI 2026', 'url' => 'https://docs.google.com/spreadsheets/d/1wnBLmuCoGVJvDbfHOkf-Ii8Af2BE5WItokbFY-Olm8s/edit?usp=sharing', 'badge' => '2026'],
                ['section' => 'presizi', 'title' => 'Akses PresiZi (s.bps.go.id/presizi)', 'url' => 'https://s.bps.go.id/presizi', 'badge' => 'PORTAL'],
                ['section' => 'presizi', 'title' => 'Persiapan Penilaian ZI 2027', 'url' => 'https://drive.google.com/file/d/1FLnpEeN2Kq6iAhlqZv2LvGzSbfmMAhL1/view?usp=drive_link'],
                ['section' => 'presizi', 'title' => 'Sosialisasi PresiZi', 'url' => 'https://docs.google.com/presentation/d/1LaK9N5OSqIxDSB9zScB2u6UFvJA9qkrC/edit?usp=drive_link&ouid=103516283142139294427&rtpof=true&sd=true'],
                ['section' => 'presizi', 'title' => 'Panduan Penggunaan PresiZi', 'url' => 'https://drive.google.com/file/d/1vJBylIft4u1KjpZb_KmKTPTs_j1jb1Pn/view?usp=drive_link'],
                ['section' => 'presizi', 'title' => 'Pedoman Evaluasi Pembangunan ZI 2026', 'url' => 'https://drive.google.com/file/d/1M2JsrYOxAf4wecx86n3G25HTiaxRyS4q/view?usp=drive_link'],
                ['section' => 'ziapp', 'title' => 'Akses ZIAPP (penilaianzi.web.bps.go.id)', 'url' => 'https://penilaianzi.web.bps.go.id', 'badge' => 'PORTAL'],
                ['section' => 'ziapp', 'title' => 'Panduan ZIAPP', 'url' => 'https://drive.google.com/file/d/1nBtPYQi0YTa-TbMgTeUQPRxmshLj-LLa/view?usp=sharing'],
                ['section' => 'ziapp', 'title' => 'Materi Launching ZIAPP', 'url' => 'https://drive.google.com/drive/folders/1oSna--2HN0_VMy7dxZn72wEKfG0dFbrv'],
                ['section' => 'ziapp', 'title' => 'Rekaman Sosialisasi ZIAPP (YouTube)', 'url' => 'https://www.youtube.com/watch?v=1AC9r5UnnLw'],
                ['section' => 'ziapp', 'title' => 'Tanya Jawab ZIAPP (Spreadsheet)', 'url' => 'https://docs.google.com/spreadsheets/d/1ANfnZ6oF6UkNFnqTBlSJa8M7LSrKb8vpBSM9ku_BKrE/edit?usp=sharing'],
            ],

            'humas' => [
                ['section' => 'portal', 'title' => 'Portal Humas BPS Kab. Bangka Barat (Sipalink)', 'url' => 'https://s.bps.go.id/Sipalink-Humas1903', 'badge' => 'UTAMA'],
                ['section' => 'sosmed', 'title' => 'Instagram @bpskabbangkabarat', 'url' => 'https://www.instagram.com/bpskabbangkabarat/', 'badge' => 'IG'],
                ['section' => 'sosmed', 'title' => 'YouTube BPS Kabupaten Bangka Barat', 'url' => 'https://www.youtube.com/channel/UCGAZVY1p74KlQbs1L1KhGtg', 'badge' => 'YT'],
                ['section' => 'sosmed', 'title' => 'Facebook bpsbabar', 'url' => 'https://www.facebook.com/bpsbabar/', 'badge' => 'FB'],
            ],

            'evaluasi' => [
                ['section' => 'skd', 'title' => 'Dashboard Survei Kebutuhan Data (SKD)', 'url' => 'https://skd.bps.go.id/SKD2022/web/hasil/dashboard/index', 'badge' => 'SKD'],
            ],
        ];

        foreach ($linksByTeam as $teamCode => $items) {
            $teamId = $teams[$teamCode] ?? null;
            if (! $teamId) {
                continue;
            }

            foreach ($items as $idx => $item) {
                Link::updateOrCreate(
                    [
                        'team_id' => $teamId,
                        'section' => $item['section'],
                        'title' => $item['title'],
                    ],
                    [
                        'description' => $item['description'] ?? null,
                        'url' => $item['url'],
                        'icon' => $item['icon'] ?? null,
                        'badge' => $item['badge'] ?? null,
                        'sort_order' => $idx + 1,
                        'is_active' => true,
                    ]
                );
            }
        }
    }
}
