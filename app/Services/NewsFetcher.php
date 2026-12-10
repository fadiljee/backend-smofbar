<?php

namespace App\Services;

use App\Models\NewsCategory;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class NewsFetcher
{
    /**
     * Lokasi spesifik Bangka Barat yang tidak ambigu (word-boundary match).
     *
     * @var array<string, string>
     */
    private const UNAMBIGUOUS_REGIONS = [
        'simpang teritip' => 'Simpang Teritip',
        'parittiga' => 'Parittiga',
        'parit tiga' => 'Parittiga',
        'tanjungkalian' => 'Tanjungkalian',
        'tanjung kalian' => 'Tanjungkalian',
        'tanjungular' => 'Tanjungular',
        'tanjung ular' => 'Tanjungular',
        'tempilang' => 'Tempilang',
        'jebus' => 'Jebus',
        'muntok' => 'Mentok',
        'kota mentok' => 'Mentok',
        'kecamatan mentok' => 'Mentok',
        'kec. mentok' => 'Mentok',
        'pelabuhan mentok' => 'Mentok',
        'kecamatan kelapa' => 'Kelapa',
        'kec. kelapa' => 'Kelapa',
        'kelurahan kelapa' => 'Kelapa',
    ];

    /**
     * Frasa komoditas/tempat di luar Bangka Barat yang mengandung kata "kelapa"
     * agar tidak salah terdeteksi sebagai Kecamatan Kelapa.
     */
    private const NON_REGION_KELAPA_PHRASES = [
        'kelapa sawit',
        'kelapa gading',
        'kelapa dua',
        'tempurung kelapa',
        'minyak kelapa',
        'buah kelapa',
        'pohon kelapa',
        'air kelapa',
        'es kelapa',
        'santan kelapa',
        'gula kelapa',
        'serat kelapa',
        'sabut kelapa',
        'daging kelapa',
        'batok kelapa',
        'limbah kelapa',
        'kopra kelapa',
        'kelapa muda',
        'kelapa parut',
        'kelapa hijau',
    ];

    private const CRIME_KEYWORDS = [
        'kriminal',
        'kejahatan',
        'tindak pidana',
        'pidana',
        'pembunuhan',
        'membunuh',
        'dibunuh',
        'bunuh diri',
        'pencurian',
        'mencuri',
        'dicuri',
        'curanmor',
        'begal',
        'perampokan',
        'dirampok',
        'penipuan',
        'penggelapan',
        'narkoba',
        'narkotika',
        'sabu',
        'ganja',
        'penganiayaan',
        'aniaya',
        'pengeroyokan',
        'tawuran',
        'penjambretan',
        'jambret',
        'pemerkosaan',
        'pencabulan',
        'asusila',
        'kdrt',
        'tersangka',
        'terdakwa',
        'ditangkap',
        'diringkus',
        'ringkus',
        'satreskrim',
        'reskrim',
        'polres',
        'polsek',
        'polda',
        'penjara',
        'lapas',
        'tahanan',
        'buronan',
        'korupsi',
        'pungli',
        'perjudian',
        'judi',
        'penyelundupan',
        'vonis',
        'mayat',
    ];

    private const FEEDS = [
        // Portal Berita & Agregasi Regional Bangka Barat
        'Google News (Bangka Barat)' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+OR+Muntok+OR+%22Kota+Mentok%22+OR+%22Pelabuhan+Mentok%22+OR+Parittiga+OR+Tempilang+OR+Jebus+OR+%22Simpang+Teritip%22+-kriminal+-polres+-ditangkap+-narkoba+-pencurian+-pembunuhan+-tersangka&hl=id&gl=ID&ceid=ID:id',
        'Google News (Ekonomi & Sektoral Babar)' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+(ekonomi+OR+inflasi+OR+timah+OR+sawit+OR+lada+OR+pertanian+OR+perikanan+OR+UMKM+OR+APBD)+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
        'Google News (Kecamatan Babar)' => 'https://news.google.com/rss/search?q=(Jebus+OR+%22Simpang+Teritip%22+OR+%22Kecamatan+Kelapa%22+OR+Tempilang+OR+Parittiga+OR+Muntok+OR+%22Kota+Mentok%22)+%22Bangka+Barat%22+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
        'Google News (Pemkab & BPS Babar)' => 'https://news.google.com/rss/search?q=(%22Pemkab+Bangka+Barat%22+OR+%22Bupati+Bangka+Barat%22+OR+%22BPS+Bangka+Barat%22+OR+%22DPRD+Bangka+Barat%22)+-kriminal+-polres&hl=id&gl=ID&ceid=ID:id',
        'ANTARA Babel' => 'https://babel.antaranews.com/rss/terkini.xml',
        'Berita Bangka' => 'https://beritabangka.com/feed/',
        'Mongabay Indonesia' => 'https://www.mongabay.co.id/feed/',

        // Media Sosial Publik (terindeks via Google News RSS)
        'Facebook (Bangka Barat)' => 'https://news.google.com/rss/search?q=site:facebook.com+%22Bangka+Barat%22+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
        'Instagram (Bangka Barat)' => 'https://news.google.com/rss/search?q=site:instagram.com+%22Bangka+Barat%22+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
        'YouTube (Bangka Barat)' => 'https://news.google.com/rss/search?q=site:youtube.com+%22Bangka+Barat%22+(ekonomi+OR+berita+OR+pemkab+OR+BPS+OR+mentok)+-kriminal+-polres&hl=id&gl=ID&ceid=ID:id',
    ];

    /**
     * Daftar kata kunci berita kriminal/kejahatan yang dikecualikan dari Nerwilis.
     *
     * @return array<int, string>
     */
    public static function crimeKeywords(): array
    {
        return self::CRIME_KEYWORDS;
    }

    public static function isCrimeNews(string $text): bool
    {
        $lower = Str::lower($text);

        foreach (self::CRIME_KEYWORDS as $keyword) {
            if (str_contains($lower, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ambil berita dari sumber RSS dan filter untuk wilayah Kabupaten Bangka Barat.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetch(): array
    {
        $categories = NewsCategory::pluck('id', 'slug');
        $items = [];

        foreach (self::FEEDS as $defaultSource => $feedUrl) {
            try {
                $response = Http::timeout(10)
                    ->withUserAgent('SMOFBAR-NewsBot/1.0 (+BPS Bangka Barat)')
                    ->get($feedUrl);

                if (! $response->successful()) {
                    continue;
                }

                $xml = @simplexml_load_string($response->body(), 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
                if (! $xml || ! isset($xml->channel->item)) {
                    continue;
                }

                foreach ($xml->channel->item as $entry) {
                    $title = trim(html_entity_decode(strip_tags((string) $entry->title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $url = trim((string) $entry->link);
                    $summary = trim(html_entity_decode(strip_tags((string) $entry->description), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                    if ($title === '' || $url === '') {
                        continue;
                    }

                    if (self::isCrimeNews($title.' '.$summary)) {
                        continue;
                    }

                    $region = $this->detectRegion($title.' '.$summary);
                    if ($region === null) {
                        continue;
                    }

                    $source = isset($entry->source) && trim((string) $entry->source) !== ''
                        ? trim((string) $entry->source)
                        : $defaultSource;

                    $publishedAt = now();
                    if (isset($entry->pubDate) && trim((string) $entry->pubDate) !== '') {
                        try {
                            $publishedAt = Carbon::parse((string) $entry->pubDate)->setTimezone(config('app.timezone', 'Asia/Jakarta'));
                        } catch (\Throwable) {
                            $publishedAt = now();
                        }
                    }

                    $categorySlug = $this->classifyCategory($title.' '.$summary);

                    $items[] = [
                        'category_id' => $categories[$categorySlug] ?? $categories['umum'] ?? null,
                        'title' => $title,
                        'url' => $url,
                        'source' => mb_substr($source, 0, 100),
                        'region' => $region,
                        'summary' => $summary !== '' ? $summary : null,
                        'published_at' => $publishedAt,
                    ];
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $items;
    }

    public function detectRegion(string $text): ?string
    {
        $lower = Str::lower($text);

        // 1. Cek lokasi spesifik Bangka Barat yang tidak ambigu
        foreach (self::UNAMBIGUOUS_REGIONS as $keyword => $regionLabel) {
            if (preg_match('/\b'.preg_quote($keyword, '/').'\b/u', $lower) === 1) {
                return $regionLabel;
            }
        }

        // 2. Cek apakah berita benar-benar menyebut wilayah Bangka Barat
        $hasBangkaBarat = preg_match('/\bbangka\s+barat\b/u', $lower) === 1
            || (preg_match('/\bbabar\b/u', $lower) === 1 && preg_match('/\b(bangka|babel|belitung)\b/u', $lower) === 1);

        if (! $hasBangkaBarat) {
            return null;
        }

        // 3. Jika sudah pasti konteks Bangka Barat, cek sub-wilayah ambigu (Kelapa / Mentok) secara aman
        $cleanedForKelapa = str_replace(self::NON_REGION_KELAPA_PHRASES, '', $lower);
        if (preg_match('/\b(kec\.?\s*kelapa|kecamatan\s+kelapa|desa\s+kelapa|pasar\s+kelapa|di\s+kelapa)\b/u', $cleanedForKelapa) === 1) {
            return 'Kelapa';
        }

        if (preg_match('/\bmentok\b/u', $lower) === 1) {
            return 'Mentok';
        }

        return 'Bangka Barat';
    }

    public function classifyCategory(string $text): string
    {
        $lower = Str::lower($text);

        return match (true) {
            str_contains($lower, 'timah') || str_contains($lower, 'tambang') => 'pertambangan',
            str_contains($lower, 'sawit') || str_contains($lower, 'lada') || str_contains($lower, 'tani') || str_contains($lower, 'kebun') => 'pertanian',
            str_contains($lower, 'nelayan') || str_contains($lower, 'ikan') || str_contains($lower, 'laut') => 'perikanan',
            str_contains($lower, 'inflasi') || str_contains($lower, 'ekonomi') || str_contains($lower, 'harga') || str_contains($lower, 'pasar') || str_contains($lower, 'umkm') => 'ekonomi',
            str_contains($lower, 'hutan') || str_contains($lower, 'mangrove') || str_contains($lower, 'lingkungan') => 'lingkungan',
            str_contains($lower, 'pemkab') || str_contains($lower, 'bupati') || str_contains($lower, 'dprd') || str_contains($lower, 'apbd') => 'pemerintahan',
            default => 'umum',
        };
    }
}
