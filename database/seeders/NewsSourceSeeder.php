<?php

namespace Database\Seeders;

use App\Models\NewsSource;
use Illuminate\Database\Seeder;

class NewsSourceSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            [
                'name' => 'Google News (Bangka Barat)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://news.google.com/rss/search?q=(%22Bangka+Barat%22+OR+Muntok+OR+%22Kota+Mentok%22+OR+%22Pelabuhan+Mentok%22+OR+Parittiga+OR+Tempilang+OR+Jebus+OR+%22Simpang+Teritip%22)+when:7d+-kriminal+-polres+-polsek+-ditangkap+-narkoba+-pencurian+-pembunuhan+-tersangka&hl=id&gl=ID&ceid=ID:id',
            ],
            [
                'name' => 'Google News (Ekonomi & Sektoral Babar)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+(ekonomi+OR+inflasi+OR+timah+OR+sawit+OR+lada+OR+pertanian+OR+perikanan+OR+UMKM+OR+APBD+OR+pelabuhan+OR+dermaga)+when:7d+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
            ],
            [
                'name' => 'Google News (Sosial & Kesejahteraan Babar)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+(stunting+OR+kemiskinan+OR+bansos+OR+pengangguran+OR+ketenagakerjaan+OR+pendidikan+OR+sekolah+OR+kesehatan+OR+puskesmas+OR+rsud+OR+kependudukan+OR+%22dana+desa%22)+when:7d+-kriminal+-polres+-ditangkap&hl=id&gl=ID&ceid=ID:id',
            ],
            [
                'name' => 'Google News (Kecamatan Babar)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://news.google.com/rss/search?q=(Jebus+OR+%22Simpang+Teritip%22+OR+%22Kecamatan+Kelapa%22+OR+Tempilang+OR+Parittiga+OR+Muntok+OR+%22Kota+Mentok%22)+%22Bangka+Barat%22+when:7d+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
            ],
            [
                'name' => 'Google News (Pemkab & BPS Babar)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://news.google.com/rss/search?q=(%22Pemkab+Bangka+Barat%22+OR+%22Bupati+Bangka+Barat%22+OR+%22BPS+Bangka+Barat%22+OR+%22DPRD+Bangka+Barat%22+OR+site:bangkabaratkab.go.id+OR+site:bangkabaratkab.bps.go.id)+when:7d+-kriminal+-polres&hl=id&gl=ID&ceid=ID:id',
            ],
            [
                'name' => 'Google News (Portal Regional Babel)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+(site:bangka.tribunnews.com+OR+site:belitung.tribunnews.com+OR+site:posbelitung.tribunnews.com+OR+site:rri.co.id+OR+site:babelpos.id+OR+site:babelpos.disway.id+OR+site:metrotvnews.com+OR+site:liputan6.com+OR+site:inews.id)+when:7d+-kriminal+-polres+-ditangkap&hl=id&gl=ID&ceid=ID:id',
            ],
            [
                'name' => 'Wow Babel (News Sitemap)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://www.wowbabel.com/sitemap-news.xml',
            ],
            [
                'name' => 'RRI Sungailiat (Regional)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://rri.co.id/sungailiat/regional/sitemap_news.xml',
            ],
            [
                'name' => 'RRI Sungailiat (Info Pemda)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://rri.co.id/sungailiat/info-pemda/sitemap_news.xml',
            ],
            [
                'name' => 'RRI Sungailiat (Bisnis & Ekonomi)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://rri.co.id/sungailiat/bisnis/sitemap_news.xml',
            ],
            [
                'name' => 'RRI Sungailiat (Kesehatan)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://rri.co.id/sungailiat/kesehatan/sitemap_news.xml',
            ],
            [
                'name' => 'Suara Bangka',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://www.suarabangka.com/feed/',
            ],
            [
                'name' => 'Negeri Laskar Pelangi',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://negerilaskarpelangi.com/feed/',
            ],
            [
                'name' => 'ANTARA Babel',
                'type' => 'rss',
                'is_active' => false,
                'url' => 'https://babel.antaranews.com/rss/terkini.xml',
            ],
            [
                'name' => 'ANTARA Babel (Bangka Barat)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://babel.antaranews.com/rss/bangka-barat.xml',
            ],
            [
                'name' => 'Babel Review',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://babelreview.co.id/feed/',
            ],
            [
                'name' => 'Fakta Berita Babel',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://faktaberita.co.id/feed/',
            ],
            [
                'name' => 'Kilas Babel',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://kilasbabel.com/feed/',
            ],
            [
                'name' => 'Detik Babel',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://detikbabel.com/feed/',
            ],
            [
                'name' => 'Bangka Terkini',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://bangkaterkini.id/feed/',
            ],
            [
                'name' => 'iNews Babel (News Sitemap)',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://babel.inews.id/sitemap.xml',
            ],
            [
                'name' => 'Mediaqu Babel',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://mediaqu.id/feed/',
            ],
            [
                'name' => 'Kabar Bangka',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://kabarbangka.com/feed/',
            ],
            [
                'name' => 'Suara Bahana',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://suarabahana.com/feed/',
            ],
            [
                'name' => 'Berita Bangka',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://beritabangka.com/feed/',
            ],
            [
                'name' => 'Mongabay Bangka Belitung',
                'type' => 'rss',
                'is_active' => true,
                'url' => 'https://mongabay.co.id/location/bangka-belitung/feed/',
            ],
            [
                'name' => 'YouTube BPS Bangka Barat',
                'type' => 'social',
                'is_active' => true,
                'url' => 'https://www.youtube.com/@bpskabupatenbangkabarat7352/streams',
            ],
            [
                'name' => 'YouTube Diskominfo Bangka Barat',
                'type' => 'social',
                'is_active' => false,
                'url' => 'https://www.youtube.com/@diskominfobangkabarat9464',
            ],
            [
                'name' => 'YouTube Diskominfo Babar Live',
                'type' => 'social',
                'is_active' => true,
                'url' => 'https://www.youtube.com/@diskominfobabarlive/streams',
            ],
            [
                'name' => 'YouTube RRI Sungailiat',
                'type' => 'social',
                'is_active' => true,
                'url' => 'https://www.youtube.com/@rri_sungailiat/videos',
            ],
            [
                'name' => 'YouTube TVRI Bangka Belitung',
                'type' => 'social',
                'is_active' => true,
                'url' => 'https://www.youtube.com/@TVRIBangkaBelitung/videos',
            ],
            [
                'name' => 'YouTube Bangkapos Official',
                'type' => 'social',
                'is_active' => true,
                'url' => 'https://www.youtube.com/@BangkaposOfficial/videos',
            ],
            [
                'name' => 'Facebook (Bangka Barat)',
                'type' => 'social',
                'is_active' => false,
                'url' => 'https://news.google.com/rss/search?q=site:facebook.com+%22Bangka+Barat%22+(ekonomi+OR+pemkab+OR+bupati+OR+bps+OR+pelabuhan+OR+sekolah+OR+kesehatan+OR+stunting+OR+umkm+OR+pertanian+OR+perikanan+OR+wisata+OR+infrastruktur)+when:7d+-kriminal+-polres+-ditangkap+-narkoba+-dirgahayu+-korem+-kodim&hl=id&gl=ID&ceid=ID:id',
            ],
            [
                'name' => 'Instagram (Bangka Barat)',
                'type' => 'social',
                'is_active' => false,
                'url' => 'https://news.google.com/rss/search?q=site:instagram.com+%22Bangka+Barat%22+when:7d+-kriminal+-polres+-ditangkap+-narkoba+-dirgahayu&hl=id&gl=ID&ceid=ID:id',
            ],
            [
                'name' => 'YouTube (Bangka Barat)',
                'type' => 'social',
                'is_active' => true,
                'url' => 'https://news.google.com/rss/search?q=site:youtube.com+%22Bangka+Barat%22+(ekonomi+OR+berita+OR+pemkab+OR+BPS+OR+mentok)+when:7d+-kriminal+-polres&hl=id&gl=ID&ceid=ID:id',
            ],
        ];

        foreach ($defaults as $src) {
            $urlHash = hash('sha256', $src['url']);
            $existing = NewsSource::query()
                ->where('url_hash', $urlHash)
                ->orWhere('name', $src['name'])
                ->first();

            if ($existing) {
                $existing->update([
                    'name' => $src['name'],
                    'url' => $src['url'],
                    'url_hash' => $urlHash,
                    'type' => $src['type'],
                    'is_active' => $src['is_active'],
                ]);
            } else {
                NewsSource::create([
                    'name' => $src['name'],
                    'url' => $src['url'],
                    'url_hash' => $urlHash,
                    'type' => $src['type'],
                    'is_active' => $src['is_active'],
                ]);
            }
        }
    }
}
