<?php

namespace App\Services;

use App\Models\NewsCategory;
use App\Models\NewsSource;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleXMLElement;

class NewsFetcher
{
    public const MAX_SYNC_AGE_DAYS = 14;

    private const USER_AGENT = 'SMOFBAR-NewsBot/1.0 (+BPS Bangka Barat)';

    private const REDIRECT_STATUSES = [301, 302, 303, 307, 308];

    private const TRACKING_QUERY_PARAMS = [
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_term',
        'utm_content',
        'utm_id',
        'fbclid',
        'gclid',
        'igshid',
        'mc_cid',
        'mc_eid',
        'ref',
    ];

    /**
     * Lokasi spesifik Bangka Barat yang tidak ambigu (word-boundary match).
     * Seluruh kawasan pelabuhan Mentok dipetakan ke "Mentok" agar selaras filter frontend.
     *
     * @var array<string, string>
     */
    private const UNAMBIGUOUS_REGIONS = [
        'simpang teritip' => 'Simpang Teritip',
        'parittiga' => 'Parittiga',
        'parit tiga' => 'Parittiga',
        'tanjungkalian' => 'Mentok',
        'tanjung kalian' => 'Mentok',
        'tanjungular' => 'Mentok',
        'tanjung ular' => 'Mentok',
        'belo laut' => 'Mentok',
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
        'desa kelapa' => 'Kelapa',
        'pasar kelapa' => 'Kelapa',
    ];

    /**
     * Frasa komoditas/tempat di luar Bangka Barat yang mengandung kata "kelapa"
     * agar tidak salah terdeteksi sebagai Kecamatan Kelapa.
     */
    private const NON_REGION_KELAPA_PHRASES = [
        'kelapa sawit',
        'kelapa gading',
        'kelapa dua',
        'kelapa kampit',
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

    /**
     * Pola daerah tetangga / luar cakupan yang ditolak jika judul tidak menyebut Bangka Barat.
     */
    private const NEIGHBORING_REGENCY_PATTERNS = [
        '/\bpangkal\s?pinang\b/u',
        '/\bsungailiat\b/u',
        '/\bkoba\b/u',
        '/\btoboali\b/u',
        '/\bbelitung\b/u',
        '/\bbeltim\b/u',
        '/\bbelitung\s+timur\b/u',
        '/\bmanggar\b/u',
        '/\btanjung\s?pandan\b/u',
        '/\bbangka\s+tengah\b/u',
        '/\bbangka\s+selatan\b/u',
        '/\bkelapa\s+kampit\b/u',
        '/\bkelapa\s+gading\b/u',
        '/\bkelapa\s+dua\b/u',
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
        'pembacokan',
        'bacok',
        'penikaman',
        'ditikam',
        'pencurian',
        'pencuri',
        'mencuri',
        'dicuri',
        'maling',
        'curanmor',
        'begal',
        'perampokan',
        'dirampok',
        'penipuan',
        'penggelapan',
        'narkoba',
        'narkotika',
        'bandar narkoba',
        'kurir sabu',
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
        'sodomi',
        'asusila',
        'kdrt',
        'tersangka',
        'terdakwa',
        'ditangkap',
        'ditahan',
        'diringkus',
        'ringkus',
        'satreskrim',
        'reskrim',
        'polres',
        'polsek',
        'polda',
        'polisi',
        'penjara',
        'lapas',
        'rutan',
        'tahanan',
        'buronan',
        'korupsi',
        'tipikor',
        'pungli',
        'perjudian',
        'judi',
        'penyelundupan',
        'vonis',
        'mayat',
        'ditemukan tewas',
        'ditemukan meninggal',
        'ditemukan tak bernyawa',
        'tidak bernyawa',
        'tewas mengenaskan',
        'penemuan kerangka',
        'kerangka manusia',
        'tengkorak',
        'penemuan mayat',
        'penemuan jasad',
        'jasad bayi',
        'kasus kematian',
        'berujung maut',
        'otaki pembunuhan',
        'gantung diri',
        'tewas tertabrak',
        'kecelakaan maut',
        'propam',
        'satlantas',
        'satnarkoba',
        'satresnarkoba',
        'kapolres',
        'kapolsek',
        'orang diamankan',
        'pelaku diamankan',
        'pria diamankan',
        'warga diamankan',
        'polisi amankan',
        'polres amankan',
    ];

    private const NOISE_TITLE_PATTERNS = [
        '/^photo(?:s)?\s+by\b/i',
        '/^reel\s+by\b/i',
        '/^video\s+by\b/i',
        '/^(bps\s+kabupaten\s+bangka\s+barat|diskominfo\s+bangka\s+barat|pemkab\s+bangka\s+barat)$/i',
        '/^halo\s+sobat\b/i',
        '/\bmengucapkan\s+selamat\s+(merayakan\s+hari|hari\s+raya|tahun\s+baru|natal|idul\s*fitri|idul\s*adha)\b/i',
        '/^berita\s+(?:dan\s+informasi|terbaru|terkini)\b.*\b(?:terkini|terbaru|hari\s+ini)\b/i',
        '/^kumpulan\s+berita\b/i',
        '/^indeks\s+berita\b/i',
        '/^daftar\s+berita\b/i',
        '/^(?:tag|topik|kategori)\s*[:|-]\s*/i',
        '/\bterkini\s+dan\s+terbaru\s+hari\s+ini\b/i',
    ];

    private const ENRICH_SKIP_HOSTS = [
        'news.google.com',
        'antaranews.com',
        'youtube.com',
        'youtu.be',
        't.me',
        'telegram.me',
    ];

    private const SOCIAL_HOSTS = [
        'instagram.com',
        'facebook.com',
        'fb.com',
        'tiktok.com',
        'x.com',
        'twitter.com',
    ];

    private const FEEDS = [
        'Google News (Bangka Barat)' => 'https://news.google.com/rss/search?q=(%22Bangka+Barat%22+OR+Muntok+OR+%22Kota+Mentok%22+OR+%22Pelabuhan+Mentok%22+OR+Parittiga+OR+Tempilang+OR+Jebus+OR+%22Simpang+Teritip%22)+when:7d+-kriminal+-polres+-polsek+-ditangkap+-narkoba+-pencurian+-pembunuhan+-tersangka&hl=id&gl=ID&ceid=ID:id',
        'Google News (Ekonomi & Sektoral Babar)' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+(ekonomi+OR+inflasi+OR+timah+OR+sawit+OR+lada+OR+pertanian+OR+perikanan+OR+UMKM+OR+APBD+OR+pelabuhan+OR+dermaga)+when:7d+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
        'Google News (Sosial & Kesejahteraan Babar)' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+(stunting+OR+kemiskinan+OR+bansos+OR+pengangguran+OR+ketenagakerjaan+OR+pendidikan+OR+sekolah+OR+kesehatan+OR+puskesmas+OR+rsud+OR+kependudukan+OR+%22dana+desa%22)+when:7d+-kriminal+-polres+-ditangkap&hl=id&gl=ID&ceid=ID:id',
        'Google News (Kecamatan Babar)' => 'https://news.google.com/rss/search?q=(Jebus+OR+%22Simpang+Teritip%22+OR+%22Kecamatan+Kelapa%22+OR+Tempilang+OR+Parittiga+OR+Muntok+OR+%22Kota+Mentok%22)+%22Bangka+Barat%22+when:7d+-kriminal+-polres+-ditangkap+-narkoba&hl=id&gl=ID&ceid=ID:id',
        'Google News (Pemkab & BPS Babar)' => 'https://news.google.com/rss/search?q=(%22Pemkab+Bangka+Barat%22+OR+%22Bupati+Bangka+Barat%22+OR+%22BPS+Bangka+Barat%22+OR+%22DPRD+Bangka+Barat%22+OR+site:bangkabaratkab.go.id+OR+site:bangkabaratkab.bps.go.id)+when:7d+-kriminal+-polres&hl=id&gl=ID&ceid=ID:id',
        'Google News (Portal Regional Babel)' => 'https://news.google.com/rss/search?q=%22Bangka+Barat%22+(site:bangka.tribunnews.com+OR+site:belitung.tribunnews.com+OR+site:posbelitung.tribunnews.com+OR+site:rri.co.id+OR+site:babelpos.id+OR+site:babelpos.disway.id+OR+site:metrotvnews.com+OR+site:liputan6.com+OR+site:inews.id)+when:7d+-kriminal+-polres+-ditangkap&hl=id&gl=ID&ceid=ID:id',
        'Wow Babel (News Sitemap)' => 'https://www.wowbabel.com/sitemap-news.xml',
        'RRI Sungailiat (Regional)' => 'https://rri.co.id/sungailiat/regional/sitemap_news.xml',
        'RRI Sungailiat (Info Pemda)' => 'https://rri.co.id/sungailiat/info-pemda/sitemap_news.xml',
        'RRI Sungailiat (Bisnis & Ekonomi)' => 'https://rri.co.id/sungailiat/bisnis/sitemap_news.xml',
        'RRI Sungailiat (Kesehatan)' => 'https://rri.co.id/sungailiat/kesehatan/sitemap_news.xml',
        'Suara Bangka' => 'https://www.suarabangka.com/feed/',
        'Negeri Laskar Pelangi' => 'https://negerilaskarpelangi.com/feed/',
        'ANTARA Babel (Bangka Barat)' => 'https://babel.antaranews.com/rss/bangka-barat.xml',
        'Babel Review' => 'https://babelreview.co.id/feed/',
        'Fakta Berita Babel' => 'https://faktaberita.co.id/feed/',
        'Kilas Babel' => 'https://kilasbabel.com/feed/',
        'Detik Babel' => 'https://detikbabel.com/feed/',
        'Bangka Terkini' => 'https://bangkaterkini.id/feed/',
        'iNews Babel (News Sitemap)' => 'https://babel.inews.id/sitemap.xml',
        'Mediaqu Babel' => 'https://mediaqu.id/feed/',
        'Kabar Bangka' => 'https://kabarbangka.com/feed/',
        'Suara Bahana' => 'https://suarabahana.com/feed/',
        'Mongabay Bangka Belitung' => 'https://mongabay.co.id/location/bangka-belitung/feed/',
    ];

    /**
     * Daftar kata kunci kategori berbasis word-boundary agar tidak salah cocok
     * terhadap imbuhan bahasa Indonesia.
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
            '/\bpelabuhan\b/u',
            '/\bdermaga\b/u',
            '/\bpenumpang\b/u',
            '/\bkapal\b/u',
            '/\blogistik\b/u',
            '/\basdp\b/u',
            '/\btransportasi\b/u',
            '/\bpelindo\b/u',
            '/\bbandara\b/u',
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

    /**
     * @var \Closure(string): bool
     */
    private \Closure $urlValidator;

    private ?string $youtubeApiKey;

    public function __construct(?callable $urlValidator = null, ?string $youtubeApiKey = null)
    {
        $this->urlValidator = $urlValidator !== null
            ? \Closure::fromCallable($urlValidator)
            : \Closure::fromCallable([self::class, 'isSafePublicUrl']);
        $this->youtubeApiKey = $youtubeApiKey;
    }

    private function youtubeApiKey(): string
    {
        if ($this->youtubeApiKey !== null) {
            return trim($this->youtubeApiKey);
        }

        return trim((string) config('services.youtube.api_key', ''));
    }

    /**
     * @return array<int, string>
     */
    public static function crimeKeywords(): array
    {
        return self::CRIME_KEYWORDS;
    }

    public static function isCrimeNews(string $text): bool
    {
        $lower = Str::lower(self::cleanText($text));

        foreach (self::CRIME_KEYWORDS as $keyword) {
            if (str_contains($lower, $keyword)) {
                return true;
            }
        }

        return false;
    }

    public static function isNoiseTitle(string $title): bool
    {
        $cleaned = self::cleanText($title);
        if ($cleaned === '' || mb_strlen($cleaned) < 12) {
            return true;
        }

        foreach (self::NOISE_TITLE_PATTERNS as $pattern) {
            if (preg_match($pattern, $cleaned) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function isTopicOrIndexUrl(string $url): bool
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts)) {
            return true;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === 'news.google.com' || str_ends_with($host, '.news.google.com')) {
            return false;
        }

        $path = trim((string) ($parts['path'] ?? ''), '/');
        if ($path === '') {
            return true;
        }

        return preg_match('/(?:^|\/)(?:tag|tags|topik|topic|topics|kategori|category|indeks|index|arsip|archive|author|penulis|search|cari)(?:\/|$)/i', '/'.$path.'/') === 1;
    }

    public static function cleanText(string $value): string
    {
        $decoded = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = str_replace(["\xC2\xA0", "\u{200B}"], ' ', $decoded);

        return trim((string) preg_replace('/\s+/u', ' ', $normalized));
    }

    public static function cleanTitle(string $rawTitle, string $source = ''): string
    {
        $title = self::cleanText($rawTitle);
        $sourceClean = self::cleanText($source);

        if ($sourceClean !== '') {
            $suffix = ' - '.$sourceClean;
            if (str_ends_with(Str::lower($title), Str::lower($suffix))) {
                $title = trim(mb_substr($title, 0, mb_strlen($title) - mb_strlen($suffix)));
            }
        }

        // Fallback untuk format Google News: "Judul Berita - Nama Media"
        $title = (string) preg_replace('/\s+-\s+[^-]{2,60}$/u', '', $title);

        return trim($title);
    }

    public static function cleanSummary(string $rawSummary, string $title, string $source = ''): ?string
    {
        $summary = self::cleanText($rawSummary);
        if ($summary === '') {
            return null;
        }

        $summary = trim((string) preg_replace('/(?:\s*(?:Selengkapnya|Baca\s+(?:selengkapnya|juga)|Read\s+more))?\s*\bThe\s+post\s+[\s\S]*$/iu', '', $summary));
        $summary = trim((string) preg_replace('/(?:\s*(?:\[\.\.\.\]|\[\x{2026}\]|Selengkapnya\.?))?\s*\bArtikel\s+[\s\S]*?\bpertama\s+kali\s+tampil\s+pada\s+[\s\S]*$/iu', '', $summary));
        $summary = trim((string) preg_replace('/(?:\s*(?:\[\.\.\.\]|\[\x{2026}\]))\s*\bArtikel\b[\s\S]*$/iu', '', $summary));
        $summary = trim((string) preg_replace('/(?:\s*(?:\[\.\.\.\]|\[\x{2026}\]|Selengkapnya\.?|Baca\s+selengkapnya\.?|Read\s+more\.?))+$/iu', '', $summary));
        if ($summary === '') {
            return null;
        }

        $sourceClean = self::cleanText($source);
        if ($sourceClean !== '') {
            $escaped = preg_quote($sourceClean, '/');
            $summary = trim((string) preg_replace('/(?:\s*[-|]\s*|\s+)'.$escaped.'$/iu', '', $summary));
        }

        $titleKey = self::normalizeComparisonKey($title);
        $summaryKey = self::normalizeComparisonKey($summary);

        if ($summaryKey === '' || $summaryKey === $titleKey) {
            return null;
        }

        if ($titleKey !== '' && str_starts_with($summaryKey, $titleKey) && mb_strlen($summaryKey) - mb_strlen($titleKey) < 20) {
            return null;
        }

        return mb_strlen($summary) > 280
            ? rtrim(mb_substr($summary, 0, 277)).'...'
            : $summary;
    }

    public static function normalizeUrl(string $url): string
    {
        $trimmed = trim($url);
        $parts = parse_url($trimmed);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return $trimmed;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';

        $queryString = '';
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $params);
            foreach (self::TRACKING_QUERY_PARAMS as $param) {
                unset($params[$param]);
            }
            if ($params !== []) {
                ksort($params);
                $queryString = '?'.http_build_query($params);
            }
        }

        return "{$scheme}://{$host}{$port}{$path}{$queryString}";
    }

    public static function computeTitleHash(string $title): string
    {
        $key = self::normalizeComparisonKey($title);
        if ($key === '') {
            $key = (string) Str::of($title)->lower()->squish();
        }

        return hash('sha256', $key);
    }

    private static function normalizeComparisonKey(string $text): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', Str::lower(self::cleanText($text)));
    }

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

    private function isAllowedUrl(string $url): bool
    {
        return (bool) ($this->urlValidator)($url);
    }

    /**
     * HTTP GET aman terhadap SSRF: redirect diikuti manual maks 3 hop
     * dan setiap URL tujuan divalidasi ulang sebelum request.
     *
     * @return array{ok: bool, status: int, body: string, url: string, error: ?string}
     */
    public function safeGet(string $url, int $maxRedirects = 3): array
    {
        $currentUrl = trim($url);

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            if (! $this->isAllowedUrl($currentUrl)) {
                return [
                    'ok' => false,
                    'status' => 0,
                    'body' => '',
                    'url' => $currentUrl,
                    'error' => 'URL tidak diizinkan (non-publik atau gagal resolusi DNS).',
                ];
            }

            try {
                $response = Http::connectTimeout(4)
                    ->timeout(10)
                    ->withOptions(['allow_redirects' => false])
                    ->withHeaders([
                        'Accept' => 'application/rss+xml, application/atom+xml, application/xml, text/xml, text/html;q=0.9, */*;q=0.8',
                        'Accept-Language' => 'id-ID,id;q=0.9,en;q=0.5',
                    ])
                    ->withUserAgent(self::USER_AGENT)
                    ->get($currentUrl);
            } catch (\Throwable $e) {
                return [
                    'ok' => false,
                    'status' => 0,
                    'body' => '',
                    'url' => $currentUrl,
                    'error' => mb_substr($e->getMessage(), 0, 220),
                ];
            }

            $status = $response->status();
            if (in_array($status, self::REDIRECT_STATUSES, true)) {
                $location = trim((string) $response->header('Location'));
                if ($location === '') {
                    return [
                        'ok' => false,
                        'status' => $status,
                        'body' => '',
                        'url' => $currentUrl,
                        'error' => "HTTP {$status} tanpa header Location.",
                    ];
                }

                if ($hop === $maxRedirects) {
                    return [
                        'ok' => false,
                        'status' => $status,
                        'body' => '',
                        'url' => $currentUrl,
                        'error' => "Terlalu banyak redirect (maks {$maxRedirects} hop).",
                    ];
                }

                $currentUrl = $this->resolveRelativeUrl($location, $currentUrl);

                continue;
            }

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'status' => $status,
                    'body' => '',
                    'url' => $currentUrl,
                    'error' => "HTTP {$status}",
                ];
            }

            return [
                'ok' => true,
                'status' => $status,
                'body' => $response->body(),
                'url' => $currentUrl,
                'error' => null,
            ];
        }

        return [
            'ok' => false,
            'status' => 0,
            'body' => '',
            'url' => $currentUrl,
            'error' => 'Gagal mengambil URL.',
        ];
    }

    /**
     * Ambil berita dari sumber aktif di DB (fallback ke FEEDS bawaan).
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetch(): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        NewsCategory::ensureDefaults();
        $categories = NewsCategory::pluck('id', 'slug');
        $items = [];

        $dbSources = NewsSource::query()->where('is_active', true)->orderBy('id')->get();

        if ($dbSources->isNotEmpty()) {
            $seenGoogleNews = false;
            foreach ($dbSources as $src) {
                $isGoogleNews = str_contains(strtolower((string) parse_url($src->url, PHP_URL_HOST)), 'news.google.com');
                if ($isGoogleNews) {
                    if ($seenGoogleNews) {
                        usleep(500_000);
                    }
                    $seenGoogleNews = true;
                }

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

        $seenGoogleNews = false;
        foreach (self::FEEDS as $defaultSource => $feedUrl) {
            $isGoogleNews = str_contains(strtolower((string) parse_url($feedUrl, PHP_URL_HOST)), 'news.google.com');
            if ($isGoogleNews) {
                if ($seenGoogleNews) {
                    usleep(500_000);
                }
                $seenGoogleNews = true;
            }

            $result = $this->fetchSingleSource($defaultSource, $feedUrl, $categories);
            array_push($items, ...$result['items']);
        }

        return $items;
    }

    /**
     * Uji satu sumber berita, simpan status terbarunya, dan kembalikan sampel hasil.
     *
     * @return array{status: string, error: ?string, resolved_url: string, items_count: int, sample: array<int, array<string, mixed>>}
     */
    public function testSource(NewsSource $source): array
    {
        NewsCategory::ensureDefaults();
        $categories = NewsCategory::pluck('id', 'slug');
        $slugById = $categories->flip();

        $result = $this->fetchSingleSource($source->name, $source->url, $categories);
        $items = $this->enrichItems($result['items'], $categories, 3);

        $source->update([
            'last_fetched_at' => now(),
            'last_status' => $result['status'],
            'last_error' => $result['error'],
            'last_items_count' => count($items),
        ]);

        $sample = array_map(static function (array $item) use ($slugById): array {
            $published = $item['published_at'] ?? null;

            return [
                'title' => $item['title'],
                'region' => $item['region'],
                'category' => $slugById->get($item['category_id'], 'umum'),
                'source' => $item['source'],
                'summary' => $item['summary'] ?? null,
                'image_url' => $item['image_url'] ?? null,
                'published_at' => $published instanceof Carbon ? $published->toIso8601String() : (string) $published,
            ];
        }, array_slice($items, 0, 5));

        return [
            'status' => count($items) > 0 ? $result['status'] : ($result['status'] === 'failed' ? 'failed' : 'empty'),
            'error' => $result['error'],
            'resolved_url' => $result['resolved_url'],
            'items_count' => count($items),
            'sample' => $sample,
        ];
    }

    /**
     * @return array{status: string, error: ?string, resolved_url: string, items: array<int, array<string, mixed>>}
     */
    public function fetchSingleSource(string $defaultSource, string $rawUrl, Collection $categories): array
    {
        $rawUrl = trim($rawUrl);
        if (! $this->isAllowedUrl($rawUrl)) {
            return [
                'status' => 'failed',
                'error' => 'URL tidak diizinkan (non-publik).',
                'resolved_url' => $rawUrl,
                'items' => [],
            ];
        }

        try {
            $telegramChannel = $this->extractTelegramChannel($rawUrl);
            if ($telegramChannel !== null) {
                return $this->fetchTelegramChannel($telegramChannel, $defaultSource, $categories);
            }

            if ($this->isYouTubeHost($rawUrl) && $this->youtubeApiKey() !== '') {
                $ytApiResult = $this->fetchYouTubeViaApi($rawUrl, $defaultSource, $categories);
                if ($ytApiResult !== null) {
                    return $ytApiResult;
                }
            }

            $targetUrl = $this->resolveFeedUrl($rawUrl);
            $resp = $this->safeGet($targetUrl);

            if (! $resp['ok']) {
                $errorMsg = $resp['error'] ?? 'Gagal mengakses sumber.';
                if ($resp['status'] === 503 && $this->isYouTubeHost($targetUrl) && $this->youtubeApiKey() === '') {
                    $errorMsg = 'YouTube RSS gagal (HTTP 503). Atur YOUTUBE_API_KEY di .env untuk memakai YouTube Data API v3.';
                }

                return [
                    'status' => 'failed',
                    'error' => $errorMsg,
                    'resolved_url' => $resp['url'],
                    'items' => [],
                ];
            }

            $finalUrl = $resp['url'];
            $body = $resp['body'];

            // 1. Coba parse sebagai XML (RSS / Atom / News Sitemap)
            $parsedXml = $this->parseXmlFeed($body, $defaultSource, $categories);
            if ($parsedXml !== null) {
                return [
                    'status' => count($parsedXml) > 0 ? 'ok' : 'empty',
                    'error' => count($parsedXml) > 0 ? null : 'Tidak ada berita relevan Bangka Barat dalam '.self::MAX_SYNC_AGE_DAYS.' hari terakhir.',
                    'resolved_url' => $finalUrl,
                    'items' => $parsedXml,
                ];
            }

            // 1b. Jika sitemapindex, ikuti 1 hop ke child sitemap yang mengandung "news"
            $newsSitemapUrl = $this->extractNewsSitemapFromIndex($body, $finalUrl);
            if ($newsSitemapUrl !== null) {
                $smResp = $this->safeGet($newsSitemapUrl);
                if (! $smResp['ok']) {
                    return [
                        'status' => 'failed',
                        'error' => 'News sitemap gagal: '.($smResp['error'] ?? 'HTTP error'),
                        'resolved_url' => $smResp['url'],
                        'items' => [],
                    ];
                }

                $smItems = $this->parseXmlFeed($smResp['body'], $defaultSource, $categories);
                if ($smItems !== null) {
                    return [
                        'status' => count($smItems) > 0 ? 'ok' : 'empty',
                        'error' => count($smItems) > 0 ? null : 'Tidak ada berita relevan Bangka Barat dalam '.self::MAX_SYNC_AGE_DAYS.' hari terakhir.',
                        'resolved_url' => $smResp['url'],
                        'items' => $smItems,
                    ];
                }
            }

            // 2. Jika YouTube handle/channel HTML, coba Atom RSS resmi lalu fallback ytInitialData tanpa API key
            if ($this->isYouTubeHost($finalUrl)) {
                $ytFeedUrl = $this->extractYouTubeFeedFromHtml($body) ?? $this->buildGoogleNewsSiteFeed($rawUrl);
                $ytResp = $this->safeGet($ytFeedUrl);
                if ($ytResp['ok']) {
                    $ytItems = $this->parseXmlFeed($ytResp['body'], $defaultSource, $categories);
                    if ($ytItems !== null) {
                        return [
                            'status' => count($ytItems) > 0 ? 'ok' : 'empty',
                            'error' => count($ytItems) > 0 ? null : 'Tidak ada video relevan Bangka Barat terbaru.',
                            'resolved_url' => $ytResp['url'],
                            'items' => $ytItems,
                        ];
                    }
                }

                $usedUrl = $finalUrl;
                $ytInitialItems = $this->parseYouTubeInitialData($body, $defaultSource, $categories);
                $urlPath = rtrim((string) parse_url($finalUrl, PHP_URL_PATH), '/');
                if (($ytInitialItems === null || $ytInitialItems === []) && ! preg_match('#/(videos|streams)$#i', $urlPath)) {
                    $parts = parse_url($finalUrl);
                    if (is_array($parts) && ! empty($parts['scheme']) && ! empty($parts['host'])) {
                        $videosUrl = $parts['scheme'].'://'.$parts['host'].$urlPath.'/videos';
                        $videosResp = $this->safeGet($videosUrl);
                        if ($videosResp['ok']) {
                            $retryItems = $this->parseYouTubeInitialData($videosResp['body'], $defaultSource, $categories);
                            if ($retryItems !== null) {
                                $ytInitialItems = $retryItems;
                                $usedUrl = $videosResp['url'];
                            }
                        }
                    }
                }

                if ($ytInitialItems !== null) {
                    return [
                        'status' => count($ytInitialItems) > 0 ? 'ok' : 'empty',
                        'error' => count($ytInitialItems) > 0 ? null : 'Tidak ada video relevan Bangka Barat dalam '.self::MAX_SYNC_AGE_DAYS.' hari terakhir.',
                        'resolved_url' => $usedUrl,
                        'items' => $ytInitialItems,
                    ];
                }

                if (! $ytResp['ok']) {
                    $errorMsg = ($ytResp['status'] === 503 && $this->youtubeApiKey() === '')
                        ? 'YouTube RSS gagal (HTTP 503). Atur YOUTUBE_API_KEY di .env untuk memakai YouTube Data API v3.'
                        : 'YouTube feed gagal: '.($ytResp['error'] ?? 'HTTP error');

                    return [
                        'status' => 'failed',
                        'error' => $errorMsg,
                        'resolved_url' => $ytResp['url'],
                        'items' => [],
                    ];
                }

                return [
                    'status' => 'empty',
                    'error' => 'Format feed YouTube tidak dikenali.',
                    'resolved_url' => $ytResp['url'],
                    'items' => [],
                ];
            }

            // 3. Jika HTML portal biasa, coba auto-discover <link rel="alternate"> lalu fallback Google News site:
            $discovered = $this->discoverFeedFromHtml($body, $finalUrl);
            $fallbackUrl = $discovered ?: $this->buildGoogleNewsSiteFeed($rawUrl);
            $fallbackResp = $this->safeGet($fallbackUrl);

            if (! $fallbackResp['ok']) {
                return [
                    'status' => 'failed',
                    'error' => 'Fallback gagal: '.($fallbackResp['error'] ?? 'HTTP error'),
                    'resolved_url' => $fallbackResp['url'],
                    'items' => [],
                ];
            }

            $fallbackItems = $this->parseXmlFeed($fallbackResp['body'], $defaultSource, $categories);
            if ($fallbackItems === null) {
                return [
                    'status' => 'empty',
                    'error' => 'Feed RSS/Atom/Sitemap tidak ditemukan pada halaman ini.',
                    'resolved_url' => $fallbackResp['url'],
                    'items' => [],
                ];
            }

            return [
                'status' => count($fallbackItems) > 0 ? 'ok' : 'empty',
                'error' => count($fallbackItems) > 0 ? null : 'Tidak ada berita relevan Bangka Barat dalam '.self::MAX_SYNC_AGE_DAYS.' hari terakhir.',
                'resolved_url' => $fallbackResp['url'],
                'items' => $fallbackItems,
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'failed',
                'error' => mb_substr($e->getMessage(), 0, 250),
                'resolved_url' => $rawUrl,
                'items' => [],
            ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function parseXmlFeed(string $body, string $defaultSource, Collection $categories): ?array
    {
        $trimmed = ltrim($body);
        if ($trimmed === '' || ! str_starts_with($trimmed, '<')) {
            return null;
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        $xml = @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if (! $xml instanceof SimpleXMLElement) {
            return null;
        }

        $cutoff = now()->subDays(self::MAX_SYNC_AGE_DAYS);
        $collected = [];

        // Format RSS 2.0
        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $entry) {
                $rawTitle = (string) $entry->title;
                $rawUrl = trim((string) $entry->link);
                $source = isset($entry->source) && trim((string) $entry->source) !== ''
                    ? self::cleanText((string) $entry->source)
                    : $defaultSource;
                $rawDesc = (string) ($entry->description ?? '');
                $contentNs = $entry->children('http://purl.org/rss/1.0/modules/content/');
                $rawContent = isset($contentNs->encoded) ? (string) $contentNs->encoded : '';
                if (self::cleanText($rawDesc) === '' && $rawContent !== '') {
                    $rawDesc = $rawContent;
                }
                $rawDate = trim((string) ($entry->pubDate ?? ''));
                $imageUrl = $this->extractImageFromXmlEntry($entry, $rawDesc, $rawContent);

                $item = $this->normalizeEntry($rawTitle, $rawUrl, $rawDesc, $rawDate, $source, $categories, $cutoff, $imageUrl);
                if ($item !== null) {
                    $collected[] = $item;
                }
            }

            return $collected;
        }

        // Format Atom (termasuk YouTube Atom XML)
        if (isset($xml->entry)) {
            foreach ($xml->entry as $entry) {
                $rawTitle = (string) $entry->title;
                $rawUrl = trim((string) $entry->link);
                if ($rawUrl === '' && isset($entry->link['href'])) {
                    $rawUrl = trim((string) $entry->link['href']);
                }

                $mediaNs = $entry->children('http://search.yahoo.com/mrss/');
                $rawDesc = (string) ($entry->summary ?? $entry->content ?? '');
                if (trim($rawDesc) === '' && isset($mediaNs->group->description)) {
                    $rawDesc = (string) $mediaNs->group->description;
                }

                $imageUrl = null;
                if (isset($mediaNs->group->thumbnail)) {
                    $imageUrl = trim((string) ($mediaNs->group->thumbnail->attributes()->url ?? ''));
                } elseif (isset($mediaNs->thumbnail)) {
                    $imageUrl = trim((string) ($mediaNs->thumbnail->attributes()->url ?? ''));
                } elseif (isset($mediaNs->group->content)) {
                    $imageUrl = trim((string) ($mediaNs->group->content->attributes()->url ?? ''));
                } elseif (isset($mediaNs->content)) {
                    $imageUrl = trim((string) ($mediaNs->content->attributes()->url ?? ''));
                }
                if ($imageUrl === '') {
                    $imageUrl = null;
                }

                $rawDate = trim((string) ($entry->published ?? $entry->updated ?? ''));
                $source = isset($entry->author->name) && trim((string) $entry->author->name) !== ''
                    ? self::cleanText((string) $entry->author->name)
                    : $defaultSource;

                $item = $this->normalizeEntry($rawTitle, $rawUrl, $rawDesc, $rawDate, $source, $categories, $cutoff, $imageUrl);
                if ($item !== null) {
                    $collected[] = $item;
                }
            }

            return $collected;
        }

        // Format News Sitemap XML (<urlset><url><news:news>...)
        if (strtolower($xml->getName()) === 'urlset' && isset($xml->url)) {
            foreach ($xml->url as $urlNode) {
                $loc = trim((string) ($urlNode->loc ?? ''));
                $newsNs = $urlNode->children('http://www.google.com/schemas/sitemap-news/0.9');
                if (! isset($newsNs->news)) {
                    continue;
                }

                $news = $newsNs->news;
                $rawTitle = (string) ($news->title ?? '');
                $rawDate = trim((string) ($news->publication_date ?? $urlNode->lastmod ?? ''));
                $pubName = trim((string) ($news->publication->name ?? ''));
                $source = $pubName !== '' ? self::cleanText($pubName) : $defaultSource;
                $extraContext = self::cleanText((string) ($news->keywords ?? ''));

                $imageNs = $urlNode->children('http://www.google.com/schemas/sitemap-image/1.1');
                $imageUrl = isset($imageNs->image->loc) ? trim((string) $imageNs->image->loc) : null;

                $item = $this->normalizeEntry($rawTitle, $loc, '', $rawDate, $source, $categories, $cutoff, $imageUrl, $extraContext);
                if ($item !== null) {
                    $collected[] = $item;
                }
            }

            return $collected;
        }

        return null;
    }

    private function extractNewsSitemapFromIndex(string $body, string $baseUrl): ?string
    {
        $trimmed = ltrim($body);
        if ($trimmed === '' || ! str_starts_with($trimmed, '<')) {
            return null;
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        $xml = @simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if (! $xml instanceof SimpleXMLElement || strtolower($xml->getName()) !== 'sitemapindex' || ! isset($xml->sitemap)) {
            return null;
        }

        $count = 0;
        foreach ($xml->sitemap as $node) {
            if ($count >= 25) {
                break;
            }
            $count++;

            $loc = trim((string) ($node->loc ?? ''));
            if ($loc === '') {
                continue;
            }

            $path = strtolower((string) parse_url($loc, PHP_URL_PATH));
            if (str_contains($path, 'news')) {
                return $this->resolveRelativeUrl($loc, $baseUrl);
            }
        }

        return null;
    }

    private function extractImageFromXmlEntry(SimpleXMLElement $entry, string $rawDesc, string $rawContent): ?string
    {
        $mediaNs = $entry->children('http://search.yahoo.com/mrss/');
        if (isset($mediaNs->content)) {
            foreach ($mediaNs->content as $mediaContent) {
                $attrs = $mediaContent->attributes();
                $url = trim((string) ($attrs->url ?? ''));
                $type = strtolower(trim((string) ($attrs->type ?? '')));
                $medium = strtolower(trim((string) ($attrs->medium ?? '')));
                if ($url !== '' && ($medium === 'image' || $type === '' || str_starts_with($type, 'image/'))) {
                    return $url;
                }
            }
        }

        if (isset($mediaNs->thumbnail)) {
            $url = trim((string) ($mediaNs->thumbnail->attributes()->url ?? ''));
            if ($url !== '') {
                return $url;
            }
        }

        if (isset($entry->enclosure)) {
            $attrs = $entry->enclosure->attributes();
            $type = strtolower(trim((string) ($attrs->type ?? '')));
            $url = trim((string) ($attrs->url ?? ''));
            if ($url !== '' && str_starts_with($type, 'image/')) {
                return $url;
            }
        }

        foreach ([$rawDesc, $rawContent] as $html) {
            if ($html !== '' && preg_match('/<img[^>]+src=["\'](https?:\/\/[^"\']+)["\']/i', $html, $match) === 1) {
                return html_entity_decode(trim($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }

        return null;
    }

    private function sanitizeImageUrl(?string $url, ?string $baseUrl = null): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || str_starts_with(strtolower($trimmed), 'data:')) {
            return null;
        }

        if ($baseUrl !== null) {
            $trimmed = $this->resolveRelativeUrl($trimmed, $baseUrl);
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return null;
        }

        $hostClean = trim($host, '[]');
        if (filter_var($hostClean, FILTER_VALIDATE_IP)) {
            if (filter_var($hostClean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
        }

        $pathLower = strtolower((string) ($parts['path'] ?? ''));
        if (preg_match('/(?:1x1|spacer|blank\.gif|pixel|tracking|beacon)/i', $pathLower) === 1) {
            return null;
        }

        return mb_substr($trimmed, 0, 1000);
    }

    /**
     * Perkaya item artikel langsung dengan JSON-LD NewsArticle / OpenGraph (dibatasi).
     * Melewati domain aggregator, sosial, dan ANTARA sesuai kepatuhan hak cipta.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function enrichItems(array $items, Collection $categories, int $maxEnrich = 15): array
    {
        $enrichedCount = 0;
        $output = [];
        $umumId = $categories->get('umum');

        foreach ($items as $item) {
            $needsSummary = empty($item['summary']);
            $needsImage = empty($item['image_url']);
            $url = trim((string) ($item['url'] ?? ''));

            if ((! $needsSummary && ! $needsImage) || $url === '' || $enrichedCount >= $maxEnrich || $this->shouldSkipEnrich($url)) {
                $output[] = $item;

                continue;
            }

            $enrichedCount++;
            $resp = $this->safeGet($url);
            if (! $resp['ok']) {
                $output[] = $item;

                continue;
            }

            $meta = $this->extractArticleMetadataFromHtml($resp['body'], $resp['url']);
            if ($meta['is_topic_page']) {
                continue;
            }

            $title = (string) ($item['title'] ?? '');
            $source = (string) ($item['source'] ?? '');

            if ($needsSummary && $meta['summary'] !== null) {
                $newSummary = self::cleanSummary($meta['summary'], $title, $source);
                if ($newSummary !== null) {
                    if (self::isCrimeNews($title.' '.$newSummary)) {
                        continue;
                    }

                    $item['summary'] = $newSummary;

                    $currentCatId = $item['category_id'] ?? $item['news_category_id'] ?? null;
                    if ($currentCatId === null || ($umumId !== null && $currentCatId === $umumId)) {
                        $newSlug = $this->classifyCategory($title.' '.$newSummary);
                        if ($newSlug !== 'umum' && isset($categories[$newSlug])) {
                            if (array_key_exists('category_id', $item) || ! array_key_exists('news_category_id', $item)) {
                                $item['category_id'] = $categories[$newSlug];
                            }
                            if (array_key_exists('news_category_id', $item)) {
                                $item['news_category_id'] = $categories[$newSlug];
                            }
                        }
                    }
                }
            }

            if ($needsImage && $meta['image_url'] !== null) {
                $safeImg = $this->sanitizeImageUrl($meta['image_url'], $resp['url']);
                if ($safeImg !== null) {
                    $item['image_url'] = $safeImg;
                }
            }

            $output[] = $item;
        }

        return $output;
    }

    private function shouldSkipEnrich(string $url): bool
    {
        $host = strtolower(preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)));
        if ($host === '') {
            return true;
        }

        foreach (self::ENRICH_SKIP_HOSTS as $skip) {
            if ($host === $skip || str_ends_with($host, '.'.$skip)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{is_topic_page: bool, summary: ?string, image_url: ?string}
     */
    private function extractArticleMetadataFromHtml(string $html, string $baseUrl): array
    {
        $hasArticleType = false;
        $isCollectionOnly = false;
        $summary = null;
        $imageUrl = null;

        if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>([\s\S]*?)<\/script>/i', $html, $matches)) {
            $articleTypes = ['newsarticle', 'article', 'reportagenewsarticle', 'blogposting'];
            $collectionTypes = ['collectionpage', 'searchresultspage'];

            foreach ($matches[1] as $rawJson) {
                $decoded = json_decode(trim(html_entity_decode($rawJson, ENT_QUOTES | ENT_HTML5, 'UTF-8')), true);
                if (! is_array($decoded)) {
                    continue;
                }

                foreach ($this->flattenJsonLdNodes($decoded) as $node) {
                    $types = $node['@type'] ?? [];
                    $typeList = array_map('strtolower', is_array($types) ? $types : [(string) $types]);

                    $nodeIsArticle = count(array_intersect($typeList, $articleTypes)) > 0;
                    $nodeIsCollection = count(array_intersect($typeList, $collectionTypes)) > 0;

                    if ($nodeIsCollection) {
                        $isCollectionOnly = true;
                    }

                    if ($nodeIsArticle) {
                        $hasArticleType = true;

                        if ($summary === null && isset($node['description']) && is_string($node['description'])) {
                            $candidate = self::cleanText($node['description']);
                            if ($candidate !== '') {
                                $summary = $candidate;
                            }
                        }

                        if ($imageUrl === null && isset($node['image'])) {
                            $imageUrl = $this->extractJsonLdImageUrl($node['image'], $baseUrl);
                        }
                    }
                }
            }
        }

        if ($isCollectionOnly && ! $hasArticleType) {
            return [
                'is_topic_page' => true,
                'summary' => null,
                'image_url' => null,
            ];
        }

        if ($summary === null || $imageUrl === null) {
            $prevUseErrors = libxml_use_internal_errors(true);
            $dom = new DOMDocument;
            $loaded = @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);

            if ($loaded) {
                $xpath = new DOMXPath($dom);

                if ($summary === null) {
                    $summary = $this->extractMetaContent($xpath, [
                        '//meta[@property="og:description"]/@content',
                        '//meta[@name="description"]/@content',
                        '//meta[@name="twitter:description"]/@content',
                    ]);
                }

                if ($imageUrl === null) {
                    $rawMetaImg = $this->extractMetaContent($xpath, [
                        '//meta[@property="og:image"]/@content',
                        '//meta[@name="twitter:image"]/@content',
                        '//meta[@property="twitter:image"]/@content',
                    ]);
                    $imageUrl = $this->sanitizeImageUrl($rawMetaImg, $baseUrl);
                }
            }
        }

        return [
            'is_topic_page' => false,
            'summary' => $summary,
            'image_url' => $imageUrl,
        ];
    }

    /**
     * @param  array<mixed>  $decoded
     * @return array<int, array<string, mixed>>
     */
    private function flattenJsonLdNodes(array $decoded): array
    {
        $nodes = [];
        $items = array_is_list($decoded) ? $decoded : [$decoded];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $nodes[] = $item;
            if (isset($item['@graph']) && is_array($item['@graph'])) {
                foreach ($item['@graph'] as $child) {
                    if (is_array($child)) {
                        $nodes[] = $child;
                    }
                }
            }
        }

        return $nodes;
    }

    private function extractJsonLdImageUrl(mixed $image, string $baseUrl): ?string
    {
        if (is_string($image)) {
            return $this->sanitizeImageUrl($image, $baseUrl);
        }

        if (! is_array($image)) {
            return null;
        }

        if (isset($image['url']) && is_string($image['url'])) {
            return $this->sanitizeImageUrl($image['url'], $baseUrl);
        }

        if (array_is_list($image) && isset($image[0])) {
            return $this->extractJsonLdImageUrl($image[0], $baseUrl);
        }

        return null;
    }

    /**
     * @param  array<int, string>  $queries
     */
    private function extractMetaContent(DOMXPath $xpath, array $queries): ?string
    {
        foreach ($queries as $query) {
            $nodes = $xpath->query($query);
            if ($nodes && $nodes->length > 0) {
                $val = self::cleanText((string) $nodes->item(0)?->nodeValue);
                if ($val !== '') {
                    return $val;
                }
            }
        }

        return null;
    }

    /**
     * @return array{status: string, error: ?string, resolved_url: string, items: array<int, array<string, mixed>>}
     */
    private function fetchTelegramChannel(string $channel, string $defaultSource, Collection $categories): array
    {
        $targetUrl = "https://t.me/s/{$channel}";
        $resp = $this->safeGet($targetUrl);

        if (! $resp['ok']) {
            return [
                'status' => 'failed',
                'error' => 'Telegram gagal: '.($resp['error'] ?? 'HTTP error'),
                'resolved_url' => $resp['url'],
                'items' => [],
            ];
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        $dom = new DOMDocument;
        $loaded = @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$resp['body'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if (! $loaded) {
            return [
                'status' => 'failed',
                'error' => 'HTML kanal Telegram tidak dapat dibaca.',
                'resolved_url' => $resp['url'],
                'items' => [],
            ];
        }

        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " tgme_widget_message ") and @data-post]');
        if (! $nodes || $nodes->length === 0) {
            return [
                'status' => 'empty',
                'error' => 'Kanal Telegram tidak memiliki pratinjau publik atau kosong.',
                'resolved_url' => $resp['url'],
                'items' => [],
            ];
        }

        $cutoff = now()->subDays(self::MAX_SYNC_AGE_DAYS);
        $collected = [];

        foreach ($nodes as $node) {
            $post = trim($node->attributes?->getNamedItem('data-post')?->nodeValue ?? '');
            if ($post === '') {
                continue;
            }

            $textNodes = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " tgme_widget_message_text ")]', $node);
            $rawText = ($textNodes && $textNodes->length > 0) ? trim((string) $textNodes->item(0)?->textContent) : '';
            if ($rawText === '') {
                continue;
            }

            $lines = array_values(array_filter(array_map('trim', preg_split('/\R+/u', $rawText) ?: [])));
            $rawTitle = $lines[0] ?? $rawText;
            if (mb_strlen($rawTitle) > 160) {
                $rawTitle = rtrim(mb_substr($rawTitle, 0, 157)).'...';
            }

            $timeNodes = $xpath->query('.//time[@datetime]', $node);
            $rawDate = ($timeNodes && $timeNodes->length > 0)
                ? trim((string) $timeNodes->item(0)?->attributes?->getNamedItem('datetime')?->nodeValue)
                : '';

            $postUrl = "https://t.me/{$post}";
            $item = $this->normalizeEntry($rawTitle, $postUrl, $rawText, $rawDate, $defaultSource, $categories, $cutoff);
            if ($item !== null) {
                $collected[] = $item;
            }
        }

        return [
            'status' => count($collected) > 0 ? 'ok' : 'empty',
            'error' => count($collected) > 0 ? null : 'Tidak ada pesan relevan Bangka Barat dalam '.self::MAX_SYNC_AGE_DAYS.' hari terakhir.',
            'resolved_url' => $resp['url'],
            'items' => $collected,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeEntry(
        string $rawTitle,
        string $rawUrl,
        string $rawDesc,
        string $rawDate,
        string $source,
        Collection $categories,
        Carbon $cutoff,
        ?string $imageUrl = null,
        string $extraContext = ''
    ): ?array {
        $title = self::cleanTitle($rawTitle, $source);
        $url = self::normalizeUrl($rawUrl);

        if ($title === '' || $url === '' || self::isNoiseTitle($title) || self::isTopicOrIndexUrl($url)) {
            return null;
        }

        $summary = self::cleanSummary($rawDesc, $title, $source);
        $secondaryContext = trim(($summary ?? '').' '.$extraContext);

        if (self::isCrimeNews($title.' '.$secondaryContext)) {
            return null;
        }

        $region = $this->detectRegionForItem($title, $secondaryContext);
        if ($region === null) {
            return null;
        }

        $publishedAt = now();
        if ($rawDate !== '') {
            try {
                $publishedAt = Carbon::parse($rawDate)->setTimezone(config('app.timezone', 'Asia/Jakarta'));
            } catch (\Throwable) {
                $publishedAt = now();
            }
        }

        if ($publishedAt->lt($cutoff)) {
            return null;
        }

        $categorySlug = $this->classifyCategory($title.' '.$secondaryContext);

        return [
            'category_id' => $categories[$categorySlug] ?? $categories['umum'] ?? null,
            'title' => $title,
            'url' => $url,
            'source' => mb_substr($source, 0, 100),
            'region' => $region,
            'summary' => $summary,
            'image_url' => $this->sanitizeImageUrl($imageUrl),
            'published_at' => $publishedAt,
        ];
    }

    private function resolveFeedUrl(string $rawUrl): string
    {
        $parts = parse_url($rawUrl);
        $host = strtolower(preg_replace('/^www\./', '', (string) ($parts['host'] ?? '')));
        $path = trim((string) ($parts['path'] ?? ''), '/');

        if ($host === 'youtube.com' || $host === 'm.youtube.com') {
            if (str_starts_with($path, 'feeds/videos.xml')) {
                return $rawUrl;
            }
            if (preg_match('#^channel/(UC[\w-]+)#', $path, $match) === 1) {
                return 'https://www.youtube.com/feeds/videos.xml?channel_id='.$match[1];
            }

            return $rawUrl;
        }

        foreach (self::SOCIAL_HOSTS as $socialHost) {
            if ($host === $socialHost || str_ends_with($host, '.'.$socialHost)) {
                return $this->buildGoogleNewsSiteFeed($rawUrl);
            }
        }

        return $rawUrl;
    }

    private function isYouTubeHost(string $url): bool
    {
        $host = strtolower(preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)));

        return $host === 'youtube.com' || $host === 'm.youtube.com';
    }

    /**
     * Ambil daftar video terbaru kanal YouTube lewat YouTube Data API v3 (1-2 unit kuota).
     * Mengembalikan null jika URL tidak dikenali atau API gagal agar bisa fallback ke Atom RSS.
     *
     * @return array{status: string, error: ?string, resolved_url: string, items: array<int, array<string, mixed>>}|null
     */
    private function fetchYouTubeViaApi(string $rawUrl, string $defaultSource, Collection $categories): ?array
    {
        $apiKey = $this->youtubeApiKey();
        if ($apiKey === '') {
            return null;
        }

        $parts = parse_url($rawUrl);
        $path = trim((string) ($parts['path'] ?? ''), '/');
        parse_str((string) ($parts['query'] ?? ''), $queryParams);

        $channelId = null;
        $handle = null;

        if (isset($queryParams['channel_id']) && preg_match('/^UC[\w-]+$/', (string) $queryParams['channel_id']) === 1) {
            $channelId = (string) $queryParams['channel_id'];
        } elseif (preg_match('#^channel/(UC[\w-]+)#', $path, $match) === 1) {
            $channelId = $match[1];
        } elseif (preg_match('#^@([\w.-]+)#', $path, $match) === 1) {
            $handle = $match[1];
        } else {
            return null;
        }

        $uploadsPlaylistId = null;
        $channelTitle = $defaultSource;

        try {
            $client = Http::connectTimeout(4)
                ->timeout(8)
                ->withHeaders(['X-Goog-Api-Key' => $apiKey]);

            if ($handle !== null) {
                $chResp = $client->get('https://www.googleapis.com/youtube/v3/channels', [
                    'part' => 'contentDetails,snippet',
                    'forHandle' => $handle,
                ]);

                if (! $chResp->successful()) {
                    Log::warning('YouTube Data API v3 fallback to Atom RSS', [
                        'step' => 'channels',
                        'status' => $chResp->status(),
                    ]);

                    return null;
                }

                $uploadsPlaylistId = trim((string) ($chResp->json('items.0.contentDetails.relatedPlaylists.uploads') ?? ''));
                $apiTitle = self::cleanText((string) ($chResp->json('items.0.snippet.title') ?? ''));
                if ($apiTitle !== '') {
                    $channelTitle = $apiTitle;
                }
            } elseif ($channelId !== null && str_starts_with($channelId, 'UC')) {
                $uploadsPlaylistId = 'UU'.substr($channelId, 2);
            }

            if ($uploadsPlaylistId === '') {
                return null;
            }

            $plResp = $client->get('https://www.googleapis.com/youtube/v3/playlistItems', [
                'part' => 'snippet',
                'playlistId' => $uploadsPlaylistId,
                'maxResults' => 15,
            ]);

            if (! $plResp->successful()) {
                Log::warning('YouTube Data API v3 fallback to Atom RSS', [
                    'step' => 'playlistItems',
                    'status' => $plResp->status(),
                ]);

                return null;
            }

            $cutoff = now()->subDays(self::MAX_SYNC_AGE_DAYS);
            $collected = [];
            $apiItems = $plResp->json('items');

            if (is_array($apiItems)) {
                foreach ($apiItems as $entry) {
                    $snippet = is_array($entry['snippet'] ?? null) ? $entry['snippet'] : [];
                    $videoId = trim((string) ($snippet['resourceId']['videoId'] ?? ''));
                    $rawTitle = (string) ($snippet['title'] ?? '');
                    $titleLower = Str::lower(trim($rawTitle));

                    if ($videoId === '' || in_array($titleLower, ['private video', 'deleted video'], true)) {
                        continue;
                    }

                    $itemChannelTitle = self::cleanText((string) ($snippet['channelTitle'] ?? $channelTitle)) ?: $channelTitle;
                    $desc = (string) ($snippet['description'] ?? '');
                    $publishedAt = trim((string) ($snippet['publishedAt'] ?? ''));
                    $thumb = (string) (
                        $snippet['thumbnails']['high']['url']
                        ?? $snippet['thumbnails']['medium']['url']
                        ?? $snippet['thumbnails']['default']['url']
                        ?? ''
                    );

                    $videoUrl = "https://www.youtube.com/watch?v={$videoId}";
                    $item = $this->normalizeEntry(
                        $rawTitle,
                        $videoUrl,
                        $desc,
                        $publishedAt,
                        $itemChannelTitle,
                        $categories,
                        $cutoff,
                        $thumb !== '' ? $thumb : null,
                        $itemChannelTitle
                    );

                    if ($item !== null) {
                        $collected[] = $item;
                    }
                }
            }

            return [
                'status' => count($collected) > 0 ? 'ok' : 'empty',
                'error' => count($collected) > 0 ? null : 'Tidak ada video relevan Bangka Barat dalam '.self::MAX_SYNC_AGE_DAYS.' hari terakhir.',
                'resolved_url' => $rawUrl,
                'items' => $collected,
            ];
        } catch (\Throwable $e) {
            Log::warning('YouTube Data API v3 fallback to Atom RSS', [
                'error' => mb_substr($e->getMessage(), 0, 180),
            ]);

            return null;
        }
    }

    public static function parseYouTubeRelativeDate(string $text, ?Carbon $now = null): ?Carbon
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $base = ($now ? $now->copy() : now())->setTimezone($tz);
        $clean = str_replace(["\xC2\xA0", "\u{200B}"], ' ', $text);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));
        $clean = trim((string) preg_replace('/^(?:streaming|streamed|ditayangkan|premiered)\s+/iu', '', $clean));

        if (preg_match('/(\d+)\s*([a-zA-Z]+)\s+(lalu|ago)\b/iu', $clean, $match) !== 1) {
            return null;
        }

        $value = (int) $match[1];
        $unit = strtolower($match[2]);
        $lang = strtolower($match[3]);

        if ($lang === 'lalu') {
            return match ($unit) {
                'dtk', 'detik' => $base->subSeconds($value),
                'mnt', 'menit' => $base->subMinutes($value),
                'jam' => $base->subHours($value),
                'h', 'hari' => $base->subDays($value),
                'mgg', 'minggu' => $base->subWeeks($value),
                'bln', 'bulan' => $base->subDays($value * 30),
                'thn', 'tahun' => $base->subDays($value * 365),
                default => null,
            };
        }

        return match ($unit) {
            's', 'sec', 'secs', 'second', 'seconds' => $base->subSeconds($value),
            'm', 'min', 'mins', 'minute', 'minutes' => $base->subMinutes($value),
            'h', 'hr', 'hrs', 'hour', 'hours' => $base->subHours($value),
            'd', 'day', 'days' => $base->subDays($value),
            'w', 'wk', 'wks', 'week', 'weeks' => $base->subWeeks($value),
            'mo', 'mos', 'month', 'months' => $base->subDays($value * 30),
            'y', 'yr', 'yrs', 'year', 'years' => $base->subDays($value * 365),
            default => null,
        };
    }

    /**
     * Ekstrak daftar video terbaru langsung dari ytInitialData HTML YouTube tanpa API key.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function parseYouTubeInitialData(string $html, string $defaultSource, Collection $categories): ?array
    {
        $jsonRaw = null;
        if (preg_match('/var\s+ytInitialData\s*=\s*(\{[\s\S]*?\});\s*<\/script>/i', $html, $match) === 1) {
            $jsonRaw = $match[1];
        } elseif (preg_match('/window\["ytInitialData"\]\s*=\s*(\{[\s\S]*?\});/i', $html, $match) === 1) {
            $jsonRaw = $match[1];
        }

        if ($jsonRaw === null) {
            return null;
        }

        $data = json_decode($jsonRaw, true);
        if (! is_array($data)) {
            return null;
        }

        $channelTitle = self::cleanText((string) ($data['metadata']['channelMetadataRenderer']['title'] ?? '')) ?: $defaultSource;
        $seen = [];
        $rawVideos = [];
        $stack = [$data];

        while ($stack !== [] && count($rawVideos) < 30) {
            $node = array_pop($stack);
            if (! is_array($node)) {
                continue;
            }

            if (isset($node['lockupViewModel']) && is_array($node['lockupViewModel'])) {
                $lv = $node['lockupViewModel'];
                $vid = trim((string) ($lv['contentId'] ?? ''));
                $ctype = (string) ($lv['contentType'] ?? '');
                if ($ctype === 'LOCKUP_CONTENT_TYPE_VIDEO' && preg_match('/^[\w-]{11}$/', $vid) === 1 && ! isset($seen[$vid])) {
                    $meta = $lv['metadata']['lockupMetadataViewModel'] ?? [];
                    $title = trim((string) ($meta['title']['content'] ?? ''));
                    $rows = $meta['metadata']['contentMetadataViewModel']['metadataRows'] ?? [];
                    $ago = '';
                    if (is_array($rows)) {
                        foreach ($rows as $row) {
                            $parts = $row['metadataParts'] ?? [];
                            if (! is_array($parts)) {
                                continue;
                            }
                            foreach ($parts as $part) {
                                $text = trim((string) ($part['text']['content'] ?? ''));
                                if ($text !== '' && preg_match('/\b(lalu|ago)\b/i', $text) === 1) {
                                    $ago = $text;
                                    break 2;
                                }
                            }
                        }
                    }

                    if ($title !== '' && $ago !== '') {
                        $seen[$vid] = true;
                        $rawVideos[] = ['id' => $vid, 'title' => $title, 'ago' => $ago];
                    }
                }
            }

            if (isset($node['videoRenderer']) && is_array($node['videoRenderer'])) {
                $vr = $node['videoRenderer'];
                $vid = trim((string) ($vr['videoId'] ?? ''));
                if (preg_match('/^[\w-]{11}$/', $vid) === 1 && ! isset($seen[$vid])) {
                    $title = trim((string) ($vr['title']['runs'][0]['text'] ?? $vr['title']['simpleText'] ?? ''));
                    $ago = trim((string) ($vr['publishedTimeText']['simpleText'] ?? ''));
                    if ($title !== '' && $ago !== '') {
                        $seen[$vid] = true;
                        $rawVideos[] = ['id' => $vid, 'title' => $title, 'ago' => $ago];
                    }
                }
            }

            foreach ($node as $child) {
                if (is_array($child)) {
                    $stack[] = $child;
                }
            }
        }

        $cutoff = now()->subDays(self::MAX_SYNC_AGE_DAYS);
        $collected = [];

        foreach ($rawVideos as $video) {
            $publishedAt = self::parseYouTubeRelativeDate($video['ago']);
            if ($publishedAt === null) {
                continue;
            }

            $videoUrl = "https://www.youtube.com/watch?v={$video['id']}";
            $thumb = "https://i.ytimg.com/vi/{$video['id']}/hqdefault.jpg";

            $item = $this->normalizeEntry(
                $video['title'],
                $videoUrl,
                '',
                $publishedAt->toIso8601String(),
                $channelTitle,
                $categories,
                $cutoff,
                $thumb,
                $channelTitle
            );

            if ($item !== null) {
                $collected[] = $item;
            }
        }

        return $collected;
    }

    private function extractYouTubeFeedFromHtml(string $html): ?string
    {
        if (preg_match('/"externalId"\s*:\s*"(UC[\w-]{10,})"/', $html, $match) === 1) {
            return 'https://www.youtube.com/feeds/videos.xml?channel_id='.$match[1];
        }

        if (preg_match('#https://www\.youtube\.com/feeds/videos\.xml\?channel_id=(UC[\w-]{10,})#', $html, $match) === 1) {
            return 'https://www.youtube.com/feeds/videos.xml?channel_id='.$match[1];
        }

        if (preg_match('#/channel/(UC[\w-]{10,})#', $html, $match) === 1) {
            return 'https://www.youtube.com/feeds/videos.xml?channel_id='.$match[1];
        }

        return null;
    }

    private function extractTelegramChannel(string $rawUrl): ?string
    {
        $parts = parse_url($rawUrl);
        $host = strtolower(preg_replace('/^www\./', '', (string) ($parts['host'] ?? '')));
        if ($host !== 't.me' && $host !== 'telegram.me') {
            return null;
        }

        $path = trim((string) ($parts['path'] ?? ''), '/');
        if (str_starts_with($path, 's/')) {
            $path = substr($path, 2);
        }

        $channel = explode('/', $path)[0] ?? '';
        if ($channel === '' || preg_match('/^[a-zA-Z0-9_]{4,64}$/', $channel) !== 1) {
            return null;
        }

        return $channel;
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

        $query = urlencode("{$siteQuery} \"Bangka Barat\" when:".self::MAX_SYNC_AGE_DAYS.'d -kriminal -polres -polsek -ditangkap -narkoba');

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

            return $this->resolveRelativeUrl($href, $baseUrl);
        }

        return null;
    }

    private function resolveRelativeUrl(string $location, string $baseUrl): string
    {
        if (str_starts_with($location, 'http://') || str_starts_with($location, 'https://')) {
            return $location;
        }

        $base = parse_url($baseUrl);
        if (! is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return $location;
        }

        $scheme = $base['scheme'];
        $host = $base['host'];
        $port = isset($base['port']) ? ':'.$base['port'] : '';

        if (str_starts_with($location, '//')) {
            return "{$scheme}:{$location}";
        }

        if (str_starts_with($location, '/')) {
            return "{$scheme}://{$host}{$port}{$location}";
        }

        $basePath = (string) ($base['path'] ?? '/');
        $dir = rtrim(dirname($basePath), '/');

        return "{$scheme}://{$host}{$port}{$dir}/{$location}";
    }

    public function detectRegion(string $text): ?string
    {
        return $this->detectRegionForItem($text, '');
    }

    private function detectRegionForItem(string $title, string $summary): ?string
    {
        $titleLower = Str::lower(self::cleanText($title));
        $combined = trim($titleLower.' '.Str::lower(self::cleanText($summary)));

        $titleHasBabar = $this->hasBangkaBaratSignal($titleLower);
        if (! $titleHasBabar && $this->hasNeighboringRegencySignal($titleLower)) {
            return null;
        }

        foreach (self::UNAMBIGUOUS_REGIONS as $keyword => $regionLabel) {
            if (preg_match('/\b'.preg_quote($keyword, '/').'\b/u', $combined) === 1) {
                return $regionLabel;
            }
        }

        $hasBangkaBarat = preg_match('/\bbangka\s+barat\b/u', $combined) === 1
            || (preg_match('/\bbabar\b/u', $combined) === 1 && preg_match('/\b(bangka|babel|belitung)\b/u', $combined) === 1);

        if (! $hasBangkaBarat) {
            return null;
        }

        $cleanedForKelapa = str_replace(self::NON_REGION_KELAPA_PHRASES, '', $combined);
        if (preg_match('/\b(kec\.?\s*kelapa|kecamatan\s+kelapa|desa\s+kelapa|pasar\s+kelapa|di\s+kelapa)\b/u', $cleanedForKelapa) === 1) {
            return 'Kelapa';
        }

        if (preg_match('/\bmentok\b/u', $combined) === 1) {
            return 'Mentok';
        }

        return 'Bangka Barat';
    }

    private function hasBangkaBaratSignal(string $lower): bool
    {
        if (preg_match('/\b(bangka\s+barat|bangkabarat|babar)\b/u', $lower) === 1) {
            return true;
        }

        foreach (array_keys(self::UNAMBIGUOUS_REGIONS) as $keyword) {
            if (preg_match('/\b'.preg_quote($keyword, '/').'\b/u', $lower) === 1) {
                return true;
            }
        }

        return preg_match('/\bmentok\b/u', $lower) === 1;
    }

    private function hasNeighboringRegencySignal(string $lower): bool
    {
        foreach (self::NEIGHBORING_REGENCY_PATTERNS as $pattern) {
            if (preg_match($pattern, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    public function classifyCategory(string $text): string
    {
        $lower = Str::lower(self::cleanText($text));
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
