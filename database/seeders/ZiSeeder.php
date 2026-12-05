<?php

namespace Database\Seeders;

use App\Models\ZiEvidence;
use App\Models\ZiPillar;
use Illuminate\Database\Seeder;

class ZiSeeder extends Seeder
{
    public function run(): void
    {
        $pilarDefs = [
            [
                'sort_order' => 1,
                'name' => 'Pilar 1: Manajemen Perubahan',
                '2027_pemenuhan' => 'https://drive.google.com/drive/folders/1UeLHu5S2DXaREq4WaFXdqR73IQ49kbld?usp=drive_link',
                '2027_reform' => 'https://drive.google.com/drive/folders/12RMSW5QrFCJYYjXIzRS2JV9AavYEcCwI',
                '2026_pemenuhan' => 'https://drive.google.com/drive/folders/1cj1vP5krJNj2LCliqtPfYvEpKVWs64QD?usp=drive_link',
                '2026_reform' => 'https://drive.google.com/drive/folders/1gfpTQ8SOR22kZAAffIiaEGdB-_geaptj?usp=drive_link',
            ],
            [
                'sort_order' => 2,
                'name' => 'Pilar 2: Penataan Tata Laksana',
                '2027_pemenuhan' => 'https://drive.google.com/drive/folders/1ZuFBWZCAcTN64C0yNRBMRXboQ7A8eWOQ?usp=drive_link',
                '2027_reform' => 'https://drive.google.com/drive/folders/14emwWg0woNAXjxAktDN2Ma9VuNFchy9m',
                '2026_pemenuhan' => 'https://drive.google.com/drive/folders/19NvaHBolSgw5382djiQ8B4RnlLgHA9Pi?usp=drive_link',
                '2026_reform' => 'https://drive.google.com/drive/folders/14iHwYXktdrfrKyfDIcwcIH1M5HPIDnbS?usp=drive_link',
            ],
            [
                'sort_order' => 3,
                'name' => 'Pilar 3: Penataan Sistem Manajemen SDM',
                '2027_pemenuhan' => 'https://drive.google.com/drive/folders/19S2-2d6FEG0YD6XhSUTjOOZDh7bK_Pgd?usp=drive_link',
                '2027_reform' => 'https://drive.google.com/drive/folders/1mAdyz2G4rwTEUHgmQcRcAnYXXKGNKHLI',
                '2026_pemenuhan' => 'https://drive.google.com/drive/folders/16C7_NS-OsT-TaIOXlzh6VkEmU0sC5UL9?usp=drive_link',
                '2026_reform' => 'https://drive.google.com/drive/folders/13d-HXslZRjPtauEfuStLVwTlZqLIUtV_?usp=drive_link',
            ],
            [
                'sort_order' => 4,
                'name' => 'Pilar 4: Penguatan Akuntabilitas',
                '2027_pemenuhan' => 'https://drive.google.com/drive/folders/1NlI_-7J0x7epS3ju_lQlE7cONgHcftHh?usp=drive_link',
                '2027_reform' => 'https://drive.google.com/drive/folders/1EIsHrMRpEVix6xLtCkptOOQCVERNeqO9',
                '2026_pemenuhan' => 'https://drive.google.com/drive/folders/1ImSKviNT1WTODqMp2tcK3biWw0MGi9W-?usp=drive_link',
                '2026_reform' => 'https://drive.google.com/drive/folders/1fvGnYFYo5wVe5SkbcDSeORAuS_rAX2IF?usp=drive_link',
            ],
            [
                'sort_order' => 5,
                'name' => 'Pilar 5: Penguatan Pengawasan',
                '2027_pemenuhan' => 'https://drive.google.com/drive/folders/1hTUnSnCwhGB5G2Y_Qwef0DydqPMNpCZC?usp=drive_link',
                '2027_reform' => 'https://drive.google.com/drive/folders/1jRGA1e4Ud_YhvzvwCBcted2Tbyc6JwUV',
                '2026_pemenuhan' => 'https://drive.google.com/drive/folders/1jZGwvNY1J7P90F-aogOBkiHLlCNo55iV?usp=drive_link',
                '2026_reform' => 'https://drive.google.com/drive/folders/1B2CxdVea87JUKL2rqOrkHP0Tr6y6XYht?usp=drive_link',
            ],
            [
                'sort_order' => 6,
                'name' => 'Pilar 6: Peningkatan Kualitas Pelayanan Publik',
                '2027_pemenuhan' => 'https://drive.google.com/drive/folders/1KwkK_xaBfgcv-gnTsZuZLkpDIAd2eQIT?usp=drive_link',
                '2027_reform' => 'https://drive.google.com/drive/folders/1JOR0HMrm3pBduo6JNwpw7IioIjObfHuR',
                '2026_pemenuhan' => 'https://drive.google.com/drive/folders/1GrFvkXHUGM6beNR48rI0D5iwMWQwRm_6?usp=drive_link',
                '2026_reform' => 'https://drive.google.com/drive/folders/1oGRRfc5Lb5DPvYt6kxsNjyBifkLeyPEL?usp=drive_link',
            ],
        ];

        foreach ($pilarDefs as $def) {
            foreach (['pemenuhan', 'reform'] as $type) {
                $pillar = ZiPillar::updateOrCreate(
                    ['type' => $type, 'name' => $def['name']],
                    ['sort_order' => $def['sort_order']]
                );

                $label = ucfirst($type);

                ZiEvidence::updateOrCreate(
                    [
                        'zi_pillar_id' => $pillar->id,
                        'year' => 2027,
                        'title' => "Folder Bukti Dukung {$label} 2027 - {$def['name']}",
                    ],
                    [
                        'url' => $def["2027_{$type}"],
                        'status' => 'review',
                    ]
                );

                ZiEvidence::updateOrCreate(
                    [
                        'zi_pillar_id' => $pillar->id,
                        'year' => 2026,
                        'title' => "Arsip Bukti Dukung {$label} 2026 - {$def['name']}",
                    ],
                    [
                        'url' => $def["2026_{$type}"],
                        'status' => 'final',
                    ]
                );
            }
        }
    }
}
