<?php

namespace Tests\Unit;

use App\Services\NewsFetcher;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewsFetcherTest extends TestCase
{
    public function test_detects_bangka_barat_regions_and_rejects_neighboring_focus(): void
    {
        $fetcher = new NewsFetcher;

        $this->assertSame('Mentok', $fetcher->detectRegion('Harga beras di Kota Mentok stabil'));
        $this->assertSame('Mentok', $fetcher->detectRegion('Arus penumpang Pelabuhan Tanjung Kalian naik'));
        $this->assertSame('Mentok', $fetcher->detectRegion('Pengelolaan Pelabuhan Tanjungular diperkuat'));
        $this->assertSame('Parittiga', $fetcher->detectRegion('Nelayan Parittiga menggelar syukuran laut'));
        $this->assertSame('Bangka Barat', $fetcher->detectRegion('BPS Bangka Barat merilis angka inflasi'));
        $this->assertNull($fetcher->detectRegion('Berita nasional dari Jakarta hari ini'));
        $this->assertNull($fetcher->detectRegion('Pemkot Pangkalpinang luncurkan program UMKM'));
        $this->assertNull($fetcher->detectRegion('Pariwisata Belitung Timur meningkat pesat'));
    }

    public function test_classifies_news_categories_including_ports_and_sosial(): void
    {
        $fetcher = new NewsFetcher;

        $this->assertSame('pertambangan', $fetcher->classifyCategory('Produksi timah di Bangka Barat meningkat'));
        $this->assertSame('pertanian', $fetcher->classifyCategory('Petani lada dan sawit panen raya'));
        $this->assertSame('perikanan', $fetcher->classifyCategory('Hasil tangkapan nelayan melimpah'));
        $this->assertSame('ekonomi', $fetcher->classifyCategory('Inflasi daerah terkendali'));
        $this->assertSame('ekonomi', $fetcher->classifyCategory('Pembangunan dermaga pelabuhan penumpang ASDP capai 98 persen'));
        $this->assertSame('lingkungan', $fetcher->classifyCategory('Rehabilitasi hutan mangrove pesisir'));
        $this->assertSame('pemerintahan', $fetcher->classifyCategory('Bupati membahas APBD bersama DPRD'));
        $this->assertSame('ketenagakerjaan', $fetcher->classifyCategory('Disnaker gelar job fair tekan pengangguran dan serap tenaga kerja'));
        $this->assertSame('kemiskinan', $fetcher->classifyCategory('Penyaluran bansos PKH dan BLT untuk tekan kemiskinan'));
        $this->assertSame('kesehatan', $fetcher->classifyCategory('Puskesmas dan posyandu gencarkan pencegahan stunting serta gizi balita'));
        $this->assertSame('pendidikan', $fetcher->classifyCategory('Disdik salurkan beasiswa bagi siswa sekolah di Bangka Barat'));
        $this->assertSame('kependudukan', $fetcher->classifyCategory('Dukcapil percepat layanan KTP penduduk dan potensi desa'));
        $this->assertSame('sosial', $fetcher->classifyCategory('Dinsos salurkan bantuan kesejahteraan sosial bagi lansia dan disabilitas'));
        $this->assertSame('umum', $fetcher->classifyCategory('Kegiatan gotong royong warga'));
    }

    public function test_filters_crime_and_cleans_titles_summaries_and_urls(): void
    {
        $this->assertTrue(NewsFetcher::isCrimeNews('Seorang pria ditemukan meninggal dunia di Tempilang'));
        $this->assertTrue(NewsFetcher::isCrimeNews('Polsek Jebus ringkus pelaku pencurian'));
        $this->assertFalse(NewsFetcher::isCrimeNews('BPS Bangka Barat rilis inflasi bulan ini'));

        $this->assertSame(
            'Harga beras di Mentok stabil',
            NewsFetcher::cleanTitle('Harga beras di Mentok stabil - Tribun Babel', 'Tribun Babel')
        );
        $this->assertNull(
            NewsFetcher::cleanSummary('Harga beras di Mentok stabil Tribun Babel', 'Harga beras di Mentok stabil', 'Tribun Babel')
        );
        $this->assertSame(
            'https://example.com/berita?a=1',
            NewsFetcher::normalizeUrl('https://example.com/berita?utm_source=ig&a=1&fbclid=xyz#top')
        );
        $this->assertTrue(NewsFetcher::isNoiseTitle('Photo by PMI Kabupaten Bangka Barat'));
        $this->assertTrue(NewsFetcher::isNoiseTitle('Diskominfo Bangka Barat'));
        $this->assertFalse(NewsFetcher::isNoiseTitle('BPS Bangka Barat rilis pertumbuhan ekonomi'));
    }

    public function test_safe_get_follows_public_redirect_and_blocks_private_redirect(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://public.example/old' => Http::response('', 301, ['Location' => 'https://public.example/new']),
            'https://public.example/new' => Http::response('<rss><channel></channel></rss>', 200),
            'https://public.example/evil' => Http::response('', 302, ['Location' => 'http://127.0.0.1/secret']),
        ]);

        $fetcher = new NewsFetcher(static fn (string $url): bool => ! str_contains($url, '127.0.0.1'));

        $ok = $fetcher->safeGet('https://public.example/old');
        $this->assertTrue($ok['ok']);
        $this->assertSame('https://public.example/new', $ok['url']);

        $blocked = $fetcher->safeGet('https://public.example/evil');
        $this->assertFalse($blocked['ok']);
        $this->assertStringContainsString('non-publik', (string) $blocked['error']);
    }

    public function test_parses_rss_with_age_cutoff_sitemap_youtube_and_telegram(): void
    {
        Http::preventStrayRequests();
        $categories = collect([
            'ekonomi' => 1,
            'pemerintahan' => 5,
            'umum' => 7,
        ]);

        $freshDate = now()->subDays(2)->toRfc2822String();
        $oldDate = now()->subDays(45)->toRfc2822String();
        $freshIso = now()->subDay()->toIso8601String();

        $rss = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0"><channel>
  <item>
    <title>Ekonomi Bangka Barat Tumbuh Positif - Media Babel</title>
    <link>https://news.example/ekonomi?utm_source=rss</link>
    <pubDate>{$freshDate}</pubDate>
    <description>Ekonomi Bangka Barat Tumbuh Positif Media Babel</description>
    <source url="https://media.example">Media Babel</source>
  </item>
  <item>
    <title>Berita Lama Bangka Barat Tahun Lalu - Media Babel</title>
    <link>https://news.example/lama</link>
    <pubDate>{$oldDate}</pubDate>
    <description>Berita lama sekali di Bangka Barat</description>
  </item>
</channel></rss>
XML;

        $sitemap = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">
  <url>
    <loc>https://portal.example/pelabuhan-mentok</loc>
    <news:news>
      <news:publication><news:name>Portal Babel</news:name></news:publication>
      <news:publication_date>{$freshIso}</news:publication_date>
      <news:title>Pelabuhan Tanjung Kalian Mentok Layani Penumpang Nataru</news:title>
    </news:news>
  </url>
</urlset>
XML;

        $ytHtml = '<script>var ytInitialData = {"externalId":"UC1234567890abcdef"};</script>';
        $ytAtom = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/">
  <entry>
    <title>Rilis Inflasi BPS Bangka Barat</title>
    <link rel="alternate" href="https://www.youtube.com/watch?v=abc123" />
    <published>{$freshIso}</published>
    <author><name>BPS Babar</name></author>
    <media:group><media:description>Paparan inflasi bulanan Kabupaten Bangka Barat secara ringkas.</media:description></media:group>
  </entry>
</feed>
XML;

        $tgHtml = '<div class="tgme_widget_message" data-post="infobabar/42"><div class="tgme_widget_message_text">Penyeberangan Pelabuhan Tanjung Kalian Mentok lancar'."\n".'Arus kendaraan di Bangka Barat meningkat terkendali.</div><time datetime="'.$freshIso.'"></time></div>';

        Http::fake([
            'https://feed.example/rss.xml' => Http::response($rss, 200),
            'https://portal.example/news-sitemap.xml' => Http::response($sitemap, 200),
            'https://www.youtube.com/@bpsbabar' => Http::response($ytHtml, 200),
            'https://www.youtube.com/feeds/videos.xml?channel_id=UC1234567890abcdef' => Http::response($ytAtom, 200),
            'https://t.me/s/infobabar' => Http::response($tgHtml, 200),
        ]);

        $fetcher = new NewsFetcher(static fn (): bool => true);

        $rssResult = $fetcher->fetchSingleSource('Feed Test', 'https://feed.example/rss.xml', $categories);
        $this->assertSame('ok', $rssResult['status']);
        $this->assertCount(1, $rssResult['items']);
        $this->assertSame('Ekonomi Bangka Barat Tumbuh Positif', $rssResult['items'][0]['title']);
        $this->assertNull($rssResult['items'][0]['summary']);
        $this->assertSame('https://news.example/ekonomi', $rssResult['items'][0]['url']);

        $sitemapResult = $fetcher->fetchSingleSource('Sitemap Test', 'https://portal.example/news-sitemap.xml', $categories);
        $this->assertSame('ok', $sitemapResult['status']);
        $this->assertCount(1, $sitemapResult['items']);
        $this->assertSame('Mentok', $sitemapResult['items'][0]['region']);
        $this->assertSame($categories['ekonomi'], $sitemapResult['items'][0]['category_id']);

        $ytResult = $fetcher->fetchSingleSource('YouTube BPS', 'https://www.youtube.com/@bpsbabar', $categories);
        $this->assertSame('ok', $ytResult['status']);
        $this->assertCount(1, $ytResult['items']);
        $this->assertSame('Bangka Barat', $ytResult['items'][0]['region']);
        $this->assertSame($categories['ekonomi'], $ytResult['items'][0]['category_id']);

        $tgResult = $fetcher->fetchSingleSource('Info Babar', 'https://t.me/infobabar', $categories);
        $this->assertSame('ok', $tgResult['status']);
        $this->assertCount(1, $tgResult['items']);
        $this->assertSame('Mentok', $tgResult['items'][0]['region']);
        $this->assertSame('https://t.me/infobabar/42', $tgResult['items'][0]['url']);
    }
}
