<?php

namespace Database\Seeders;

use App\Models\BimtekArchive;
use App\Models\SektoralAgenda;
use App\Models\SektoralModule;
use Illuminate\Database\Seeder;

class SektoralSeeder extends Seeder
{
    public function run(): void
    {
        $agendas = [
            [
                'year' => 2026,
                'series' => 1,
                'title' => 'Identifikasi & Rekomendasi Kegiatan Statistik',
                'scheduled_at' => '2026-03-31 09:00:00',
                'zoom_url' => 'https://us06web.zoom.us/j/84344215589?pwd=OT1xevtEabLTZvmVkA8QacqwqbYEEN.1',
                'attendance_url' => 'https://daftarhadir.web.bps.go.id/#/go/ZB5Ua',
                'certificate_url' => 'https://drive.google.com/drive/folders/1eSYhCSRvGMhVqiwOSTDwrZ_6_PQWYRr6',
            ],
            [
                'year' => 2026,
                'series' => 2,
                'title' => 'Proses Bisnis Statistik dan Sistem Statistik Nasional',
                'scheduled_at' => '2026-04-08 09:00:00',
                'zoom_url' => 'https://us06web.zoom.us/j/88154282328?pwd=0jfW5n6sQ7H0FE8l1hUzjqscQNXP4D.1',
                'attendance_url' => 'https://daftarhadir.web.bps.go.id/#/go/_qbNs',
                'certificate_url' => 'https://drive.google.com/drive/folders/1oFVlqUAU7dAB0UlDoTjv8ryvnGQ-C-ix?usp=drive_link',
            ],
            [
                'year' => 2026,
                'series' => 3,
                'title' => 'Kualitas Data dan Kelembagaan',
                'scheduled_at' => '2026-04-15 09:00:00',
                'zoom_url' => 'https://us06web.zoom.us/j/86718982576?pwd=gCtRgEcusb1gaqTVZonl6YmQSdyirZ.1',
                'attendance_url' => 'http://s.bps.go.id/1903_daftarhadirsektoral26',
                'certificate_url' => 'https://docs.google.com/spreadsheets/d/1tFREHfwmqLmEwyG7ADha1t9X2uxMDHJBIjawzsxKi5g/edit?usp=sharing',
            ],
            [
                'year' => 2026,
                'series' => 4,
                'title' => 'Standar Data dan Metadata',
                'scheduled_at' => '2026-04-22 09:00:00',
                'zoom_url' => 'http://s.bps.go.id/1903_zoomsektoral26',
                'attendance_url' => 'http://s.bps.go.id/1903_daftarhadirsektoral26',
                'certificate_url' => null,
            ],
        ];

        foreach ($agendas as $agenda) {
            SektoralAgenda::updateOrCreate(
                ['year' => $agenda['year'], 'series' => $agenda['series']],
                $agenda
            );
        }

        $modules = [
            [
                'title' => 'MODUL 01 - Satu Data',
                'description' => 'Modul Pembinaan Statistik Sektoral: Prinsip & Tata Kelola Satu Data Indonesia.',
                'url' => 'https://drive.google.com/file/d/1BHlmbpidbPI1GRpAP34S3ZVe4MFvdw78/view?usp=sharing',
                'sort_order' => 1,
            ],
            [
                'title' => 'MODUL 02 - Kualitas Data',
                'description' => 'Modul Pembinaan Statistik Sektoral: Penjaminan Kualitas Data Statistik.',
                'url' => 'https://drive.google.com/file/d/1v1IcLfxloUwB5EuwNfl0HoANEaPWeLz1/view?usp=sharing',
                'sort_order' => 2,
            ],
            [
                'title' => 'MODUL 03 - Proses Bisnis Kegiatan',
                'description' => 'Modul Pembinaan Statistik Sektoral: Generic Statistical Business Process Model (GSBPM).',
                'url' => 'https://drive.google.com/file/d/1PBI1KCliyd_XbLVnElTCeWZ54sDzzuz4/view?usp=drive_link',
                'sort_order' => 3,
            ],
            [
                'title' => 'MODUL 04 - Kelembagaan',
                'description' => 'Modul Pembinaan Statistik Sektoral: Penguatan Kelembagaan Statistik.',
                'url' => 'https://drive.google.com/file/d/1bAfBrxjS1gegazDpduTVfQJBzbs652Pq/view?usp=sharing',
                'sort_order' => 4,
            ],
            [
                'title' => 'MODUL 05 - Sistem Statistik Nasional',
                'description' => 'Modul Pembinaan Statistik Sektoral: Sistem Statistik Nasional (SSN).',
                'url' => 'https://drive.google.com/file/d/140ALvveaj9c1P6aqmgfs0rd01XadWXf_/view?usp=drive_link',
                'sort_order' => 5,
            ],
        ];

        foreach ($modules as $mod) {
            SektoralModule::updateOrCreate(
                ['title' => $mod['title']],
                $mod
            );
        }

        $archives = [
            [
                'year' => 2025,
                'title' => 'BIMTEK SERIES 1: Optimalisasi Proses Bisnis Statistik Menuju Satu Data Indonesia',
                'url' => 'https://drive.google.com/drive/folders/1as9ETnoFggYQ_-9WsUE0HvAjVDrzjA7s?usp=sharing',
                'held_at' => '2025-05-21',
            ],
            [
                'year' => 2025,
                'title' => 'BIMTEK SERIES 2: Penguatan Kelembagaan untuk Menghasilkan Statistik yang Berkualitas',
                'url' => 'https://drive.google.com/drive/folders/1xdQwoWrgesWmCaijmC7hUem3OxMOx1wx?usp=sharing',
                'held_at' => '2025-05-27',
            ],
            [
                'year' => 2025,
                'title' => 'BIMTEK SERIES 3: Penyusunan Metadata Statistik untuk Mendukung Sistem Statistik Nasional',
                'url' => 'https://drive.google.com/drive/folders/1zXUhow1ba7dm4e-oQW8943Jjv9cJIXqk?usp=drive_link',
                'held_at' => '2025-06-11',
            ],
        ];

        foreach ($archives as $archive) {
            BimtekArchive::updateOrCreate(
                ['year' => $archive['year'], 'title' => $archive['title']],
                $archive
            );
        }
    }
}
