<?php

namespace App\Services;

use App\Models\NewsCategory;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class NewsFetcher
{
    private const REGION_KEYWORDS = [
        'bangka barat',
        'mentok',
        'muntok',
        'parittiga',
        'simpang teritip',
        'jebus',
        'kelapa',
        'tempilang',
        'tanjungkalian',
        'tanjungular',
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
        'Google News (Bangka Barat)' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+OR+Mentok+OR+Muntok+OR+Parittiga+OR+Tempilang+-kriminal+-polres+-ditangkap+-narkoba+-pencurian+-pembunuhan+-tersangka&hl=id&gl=ID&ceid=ID:id',
        'Google News (Ekonomi & Sektoral Babar)' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+(ekonomi+OR+inflasi+OR+timah+OR+sawit+OR+lada+OR+pertanian+OR+perikanan+OR+UMKM+OR+APBD)+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
        'Google News (Kecamatan Babar)' => 'https://news.google.com/rss/search?q=(Jebus+OR+%22Simpang+Teritip%22+OR+Kelapa+OR+Tempilang+OR+Parittiga+OR+Mentok)+%22Bangka+Barat%22+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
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

        foreach (self::REGION_KEYWORDS as $keyword) {
            if (str_contains($lower, $keyword)) {
                return Str::title($keyword);
            }
        }

        return null;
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
