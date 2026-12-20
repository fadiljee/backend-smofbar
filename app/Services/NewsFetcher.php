<?php

namespace App\Services;

use App\Models\NewsCategory;
use App\Models\NewsSource;
use Carbon\Carbon;
use Illuminate\Support\Collection;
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

    private const SOCIAL_HOSTS = [
        'instagram.com',
        'facebook.com',
        'fb.com',
        'tiktok.com',
        'x.com',
        'twitter.com',
        'youtube.com',
    ];

    /**
     * Validasi URL publik yang aman (mencegah SSRF ke localhost / IP privat).
     */
    public static function isSafePublicUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        $hostClean = trim($host, '[]');
        if (filter_var($hostClean, FILTER_VALIDATE_IP)) {
            return filter_var($hostClean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        $records = @dns_get_record($hostClean, DNS_A | DNS_AAAA);
        if (! is_array($records) || $records === []) {
            return false;
        }

        foreach ($records as $rec) {
            $ip = $rec['ip'] ?? $rec['ipv6'] ?? null;
            if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ambil berita dari sumber RSS/portal/sosmed aktif di DB (fallback ke FEEDS bawaan).
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetch(): array
    {
        NewsCategory::ensureDefaults();
        $categories = NewsCategory::pluck('id', 'slug');
        $items = [];

        $dbSources = NewsSource::query()->where('is_active', true)->orderBy('id')->get();

        if ($dbSources->isNotEmpty()) {
            foreach ($dbSources as $src) {
                $result = $this->fetchSingleSource($src->name, $src->url, $categories);
                $src->update([
                    'last_fetched_at' => now(),
                    'last_status' => $result['status'],
                    'last_error' => $result['error'],
                    'last_items_count' => count($result['items']),
                ]);
                array_push($items, ...$result['items']);
            }

            return $items;
        }

        foreach (self::FEEDS as $defaultSource => $feedUrl) {
            $result = $this->fetchSingleSource($defaultSource, $feedUrl, $categories);
            array_push($items, ...$result['items']);
        }

        return $items;
    }

    /**
     * @return array{status: string, error: ?string, items: array<int, array<string, mixed>>}
     */
    private function fetchSingleSource(string $defaultSource, string $rawUrl, Collection $categories): array
    {
        if (! self::isSafePublicUrl($rawUrl)) {
            return ['status' => 'failed', 'error' => 'URL tidak diizinkan (non-publik).', 'items' => []];
        }

        try {
            $targetUrl = $this->resolveFeedUrl($rawUrl);
            if (! self::isSafePublicUrl($targetUrl)) {
                return ['status' => 'failed', 'error' => 'URL feed hasil resolve tidak aman.', 'items' => []];
            }

            $response = Http::timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->withUserAgent('SMOFBAR-NewsBot/1.0 (+BPS Bangka Barat)')
                ->get($targetUrl);

            if (! $response->successful()) {
                return ['status' => 'failed', 'error' => 'HTTP '.$response->status(), 'items' => []];
            }

            $body = $response->body();
            $xml = @simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);

            // Jika bukan XML feed langsung (mis. halaman portal HTML), coba auto-discover <link rel="alternate"> atau fallback Google News site:
            if (! $xml || (! isset($xml->channel->item) && ! isset($xml->entry))) {
                $discovered = $this->discoverFeedFromHtml($body, $targetUrl);
                $fallbackUrl = $discovered ?: $this->buildGoogleNewsSiteFeed($rawUrl);

                if (! self::isSafePublicUrl($fallbackUrl)) {
                    return ['status' => 'failed', 'error' => 'Feed RSS tidak ditemukan.', 'items' => []];
                }

                $retry = Http::timeout(10)
                    ->withOptions(['allow_redirects' => false])
                    ->withUserAgent('SMOFBAR-NewsBot/1.0 (+BPS Bangka Barat)')
                    ->get($fallbackUrl);

                if (! $retry->successful()) {
                    return ['status' => 'failed', 'error' => 'Fallback HTTP '.$retry->status(), 'items' => []];
                }

                $xml = @simplexml_load_string($retry->body(), 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
                if (! $xml || (! isset($xml->channel->item) && ! isset($xml->entry))) {
                    return ['status' => 'empty', 'error' => 'Format feed tidak dikenali.', 'items' => []];
                }
            }

            $entries = isset($xml->channel->item) ? $xml->channel->item : $xml->entry;
            $collected = [];

            foreach ($entries as $entry) {
                $title = trim(html_entity_decode(strip_tags((string) $entry->title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

                // Dukung RSS <link>text</link> dan Atom <link href="..."/>
                $url = trim((string) $entry->link);
                if ($url === '' && isset($entry->link['href'])) {
                    $url = trim((string) $entry->link['href']);
                }

                $rawDesc = isset($entry->description) ? (string) $entry->description : (string) ($entry->summary ?? $entry->content ?? '');
                $summary = trim(html_entity_decode(strip_tags($rawDesc), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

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
                $rawDate = trim((string) ($entry->pubDate ?? $entry->published ?? $entry->updated ?? ''));
                if ($rawDate !== '') {
                    try {
                        $publishedAt = Carbon::parse($rawDate)->setTimezone(config('app.timezone', 'Asia/Jakarta'));
                    } catch (\Throwable) {
                        $publishedAt = now();
                    }
                }

                $categorySlug = $this->classifyCategory($title.' '.$summary);

                $collected[] = [
                    'category_id' => $categories[$categorySlug] ?? $categories['umum'] ?? null,
                    'title' => $title,
                    'url' => $url,
                    'source' => mb_substr($source, 0, 100),
                    'region' => $region,
                    'summary' => $summary !== '' ? $summary : null,
                    'published_at' => $publishedAt,
                ];
            }

            return [
                'status' => count($collected) > 0 ? 'ok' : 'empty',
                'error' => null,
                'items' => $collected,
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 250),
                'items' => [],
            ];
        }
    }

    private function resolveFeedUrl(string $rawUrl): string
    {
        $parts = parse_url($rawUrl);
        $host = strtolower(preg_replace('/^www\./', '', (string) ($parts['host'] ?? '')));
        $path = trim((string) ($parts['path'] ?? ''), '/');

        // YouTube RSS resmi sudah valid
        if ($host === 'youtube.com' && str_starts_with($path, 'feeds/videos.xml')) {
            return $rawUrl;
        }

        // Link sosmed langsung -> ubah ke Google News RSS site:<host>/<handle> agar stabil di shared hosting
        foreach (self::SOCIAL_HOSTS as $socialHost) {
            if ($host === $socialHost || str_ends_with($host, '.'.$socialHost)) {
                return $this->buildGoogleNewsSiteFeed($rawUrl);
            }
        }

        return $rawUrl;
    }

    private function buildGoogleNewsSiteFeed(string $rawUrl): string
    {
        $parts = parse_url($rawUrl);
        $host = strtolower(preg_replace('/^www\./', '', (string) ($parts['host'] ?? '')));
        $path = trim((string) ($parts['path'] ?? ''), '/');
        $firstSegment = $path !== '' ? explode('/', $path)[0] : '';

        $siteQuery = ($firstSegment !== '' && ! str_contains($firstSegment, '.'))
            ? "site:{$host}/{$firstSegment}"
            : "site:{$host}";

        $query = urlencode("{$siteQuery} \"Bangka Barat\" -kriminal -polres -ditangkap -narkoba");

        return "https://news.google.com/rss/search?q={$query}&hl=id&gl=ID&ceid=ID:id";
    }

    private function discoverFeedFromHtml(string $html, string $baseUrl): ?string
    {
        if (! preg_match_all('/<link[^>]+rel=["\']alternate["\'][^>]*>/i', $html, $matches)) {
            return null;
        }

        foreach ($matches[0] as $tag) {
            if (! preg_match('/type=["\']application\/(rss|atom)\+xml["\']/i', $tag)) {
                continue;
            }
            if (! preg_match('/href=["\']([^"\']+)["\']/i', $tag, $hrefMatch)) {
                continue;
            }

            $href = html_entity_decode(trim($hrefMatch[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($href === '') {
                continue;
            }

            if (str_starts_with($href, 'http://') || str_starts_with($href, 'https://')) {
                return $href;
            }

            $base = parse_url($baseUrl);
            if (! empty($base['scheme']) && ! empty($base['host'])) {
                $prefix = $base['scheme'].'://'.$base['host'];

                return str_starts_with($href, '/') ? $prefix.$href : $prefix.'/'.$href;
            }
        }

        return null;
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

    /**
     * Daftar kata kunci kategori berbasis word-boundary agar tidak salah cocok
     * terhadap imbuhan bahasa Indonesia (mis. "diberikan"/"menyajikan" != "ikan",
     * "Belo Laut" != "laut", "teladan" != "lada").
     *
     * @var array<string, array<int, string>>
     */
    private const CATEGORY_PATTERNS = [
        'pertambangan' => [
            '/\btimah\b/u',
            '/\bpertambangan\b/u',
            '/\btambang\b/u',
            '/\bsmelter\b/u',
            '/\bmineral\b/u',
            '/\bnikel\b/u',
            '/\bbauksit\b/u',
            '/\bpt\s+timah\b/u',
            '/\bti\s+ilegal\b/u',
        ],
        'pertanian' => [
            '/\bpertanian\b/u',
            '/\bpetani\b/u',
            '/\bkelapa\s+sawit\b/u',
            '/\bsawit\b/u',
            '/\blada\b/u',
            '/\bperkebunan\b/u',
            '/\bkebun\b/u',
            '/\bpadi\b/u',
            '/\bberas\b/u',
            '/\bpanen\b/u',
            '/\balsintan\b/u',
            '/\bpupuk\b/u',
            '/\bpeternakan\b/u',
            '/\bholtikultura\b/u',
            '/\bhortikultura\b/u',
            '/\bkomoditas\s+pangan\b/u',
        ],
        'perikanan' => [
            '/\bperikanan\b/u',
            '/\bnelayan\b/u',
            '/\bikan\b/u',
            '/\bbudidaya\s+ikan\b/u',
            '/\bhasil\s+tangkap\b/u',
            '/\btangkapan\s+ikan\b/u',
            '/\budang\b/u',
            '/\bcumi\b/u',
            '/\bkepiting\b/u',
            '/\bkelautan\b/u',
            '/\bhasil\s+laut\b/u',
            '/\bmelaut\b/u',
            '/\bpelabuhan\s+perikanan\b/u',
            '/\btpi\b/u',
        ],
        'ekonomi' => [
            '/\binflasi\b/u',
            '/\bdeflasi\b/u',
            '/\bekonomi\b/u',
            '/\bpdrb\b/u',
            '/\bihk\b/u',
            '/\bharga\b/u',
            '/\bpasar\b/u',
            '/\bumkm\b/u',
            '/\bperdagangan\b/u',
            '/\binvestasi\b/u',
            '/\bekspor\b/u',
            '/\bimpor\b/u',
            '/\bsembako\b/u',
            '/\bdaya\s+beli\b/u',
            '/\bkoperasi\b/u',
            '/\bpariwisata\b/u',
            '/\bhotel\b/u',
            '/\btpk\b/u',
            '/\btpid\b/u',
        ],
        'lingkungan' => [
            '/\blingkungan\b/u',
            '/\bhutan\b/u',
            '/\bmangrove\b/u',
            '/\bkonservasi\b/u',
            '/\bsampah\b/u',
            '/\breklamasi\b/u',
            '/\bbanjir\b/u',
            '/\bkarhutla\b/u',
            '/\bcuaca\b/u',
            '/\bbmkg\b/u',
            '/\biklim\b/u',
            '/\bpenghijauan\b/u',
        ],
        'ketenagakerjaan' => [
            '/\bketenagakerjaan\b/u',
            '/\btenaga\s+kerja\b/u',
            '/\bpengangguran\b/u',
            '/\blapangan\s+kerja\b/u',
            '/\blowongan\s+kerja\b/u',
            '/\bsakernas\b/u',
            '/\bumk\b/u',
            '/\bump\b/u',
            '/\bburuh\b/u',
            '/\bpekerja\b/u',
            '/\bphk\b/u',
            '/\bjob\s+fair\b/u',
            '/\bdisnaker\b/u',
            '/\bblk\b/u',
            '/\bpelatihan\s+kerja\b/u',
        ],
        'kemiskinan' => [
            '/\bkemiskinan\b/u',
            '/\bmiskin\b/u',
            '/\bbansos\b/u',
            '/\bbantuan\s+sosial\b/u',
            '/\bpkh\b/u',
            '/\bbpnt\b/u',
            '/\bblt\b/u',
            '/\bdtks\b/u',
            '/\bdesil\b/u',
            '/\bsusenas\b/u',
            '/\bprasejahtera\b/u',
            '/\bsubsidi\b/u',
            '/\bsembako\s+murah\b/u',
            '/\boperasi\s+pasar\b/u',
        ],
        'kesehatan' => [
            '/\bstunting\b/u',
            '/\bkesehatan\b/u',
            '/\bpuskesmas\b/u',
            '/\brsud\b/u',
            '/\brumah\s+sakit\b/u',
            '/\bgizi\b/u',
            '/\bposyandu\b/u',
            '/\bbpjs\s+kesehatan\b/u',
            '/\bimunisasi\b/u',
            '/\bvaksin\b/u',
            '/\bdbd\b/u',
            '/\bdemam\s+berdarah\b/u',
            '/\bsanitasi\b/u',
            '/\bdinkes\b/u',
            '/\btenaga\s+medis\b/u',
        ],
        'pendidikan' => [
            '/\bpendidikan\b/u',
            '/\bsekolah\b/u',
            '/\bsiswa\b/u',
            '/\bpelajar\b/u',
            '/\bguru\b/u',
            '/\bbeasiswa\b/u',
            '/\bpaud\b/u',
            '/\bsmp\b/u',
            '/\bsma\b/u',
            '/\bsmk\b/u',
            '/\bmadrasah\b/u',
            '/\bliterasi\b/u',
            '/\bdisdik\b/u',
            '/\bkuliah\b/u',
            '/\bputus\s+sekolah\b/u',
        ],
        'kependudukan' => [
            '/\bkependudukan\b/u',
            '/\bpenduduk\b/u',
            '/\bsensus\s+penduduk\b/u',
            '/\bdukcapil\b/u',
            '/\bdisdukcapil\b/u',
            '/\bktp\b/u',
            '/\bkelahiran\b/u',
            '/\btransmigrasi\b/u',
            '/\bpodes\b/u',
            '/\bpotensi\s+desa\b/u',
            '/\bdana\s+desa\b/u',
            '/\bpembangunan\s+desa\b/u',
            '/\bbumdes\b/u',
            '/\bkepala\s+desa\b/u',
            '/\bkades\b/u',
        ],
        'sosial' => [
            '/\bdinsos\b/u',
            '/\bkesejahteraan\s+sosial\b/u',
            '/\bdisabilitas\b/u',
            '/\blansia\b/u',
            '/\bpanti\s+asuhan\b/u',
            '/\banak\s+yatim\b/u',
            '/\bkarang\s+taruna\b/u',
            '/\bperlindungan\s+anak\b/u',
            '/\bperempuan\s+dan\s+anak\b/u',
            '/\bkorban\s+bencana\b/u',
            '/\bbakti\s+sosial\b/u',
            '/\bposyandu\b/u',
        ],
        'pemerintahan' => [
            '/\bpemkab\b/u',
            '/\bbupati\b/u',
            '/\bwakil\s+bupati\b/u',
            '/\bsekda\b/u',
            '/\bdprd\b/u',
            '/\bapbd\b/u',
            '/\bopd\b/u',
            '/\bpemda\b/u',
            '/\bkpu\b/u',
            '/\bbawaslu\b/u',
            '/\bbps\b/u',
            '/\bkejari\b/u',
            '/\bkejaksaan\b/u',
            '/\bkantah\b/u',
            '/\bkemenag\b/u',
        ],
    ];

    public function classifyCategory(string $text): string
    {
        $lower = Str::lower($text);
        // Bersihkan frasa lokasi "belo laut" agar tidak bias ke sektor kelautan
        $cleaned = str_replace('belo laut', '', $lower);

        $bestCategory = 'umum';
        $bestScore = 0;

        foreach (self::CATEGORY_PATTERNS as $slug => $patterns) {
            $score = 0;
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $cleaned) === 1) {
                    $score++;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestCategory = $slug;
            }
        }

        return $bestCategory;
    }
}
