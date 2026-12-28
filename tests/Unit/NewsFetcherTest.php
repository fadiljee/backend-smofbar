<?php

namespace Tests\Unit;

use App\Services\NewsFetcher;
use Illuminate\Http\Client\Request;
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

    public function test_filters_topic_pages_and_subtle_incident_keywords(): void
    {
        $this->assertTrue(NewsFetcher::isNoiseTitle('Berita dan Informasi banjir bangka barat Terkini dan Terbaru Hari Ini'));
        $this->assertTrue(NewsFetcher::isNoiseTitle('Kumpulan Berita Ekonomi Bangka Barat'));
        $this->assertTrue(NewsFetcher::isNoiseTitle('Topik: Pelabuhan Mentok'));
        $this->assertFalse(NewsFetcher::isNoiseTitle('Pelabuhan Tanjung Kalian Tambah Trip Harian'));

        $this->assertTrue(NewsFetcher::isTopicOrIndexUrl('https://portal.example/tag/bangka-barat'));
        $this->assertTrue(NewsFetcher::isTopicOrIndexUrl('https://portal.example/topik/banjir'));
        $this->assertTrue(NewsFetcher::isTopicOrIndexUrl('https://portal.example/kategori/ekonomi'));
        $this->assertTrue(NewsFetcher::isTopicOrIndexUrl('https://portal.example/'));
        $this->assertFalse(NewsFetcher::isTopicOrIndexUrl('https://portal.example/lokal/1234/inflasi-babar'));
        $this->assertFalse(NewsFetcher::isTopicOrIndexUrl('https://news.google.com/rss/articles/CBMiTest'));

        $this->assertTrue(NewsFetcher::isCrimeNews('Penemuan Kerangka di Bangka Barat'));
        $this->assertTrue(NewsFetcher::isCrimeNews('Tengkorak Misterius di Kebun Sawit Bangka Barat'));
        $this->assertTrue(NewsFetcher::isCrimeNews('Dua Orang Diamankan dalam Kasus Kematian di Kebun Sawit'));
        $this->assertTrue(NewsFetcher::isCrimeNews('Propam Cek Kesiapan Personel Posyan Tanjung Kalian'));
        $this->assertFalse(NewsFetcher::isCrimeNews('BPS Bangka Barat rilis data kemiskinan dan kesehatan'));

        $this->assertSame(
            'BANGKA BARAT - PT TIMAH menyalurkan bantuan sosial',
            NewsFetcher::cleanSummary(
                'BANGKA BARAT - PT TIMAH menyalurkan bantuan sosial Selengkapnya The post PT TIMAH Dukung Perayaan appeared first on Suara Bangka.',
                'PT TIMAH Dukung Perayaan',
                'Suara Bangka'
            )
        );
        $this->assertSame(
            'FAKTA BERITA, BANGKA BARAT - Banjir merendam jalan penghubung',
            NewsFetcher::cleanSummary(
                'FAKTA BERITA, BANGKA BARAT - Banjir merendam jalan penghubung [...] Artikel Banjir Rendam Jalan pertama kali tampil pada Fakta Berita.',
                'Banjir Rendam Jalan',
                'Fakta Berita Babel'
            )
        );
    }

    public function test_resolves_sitemapindex_extracts_images_and_uses_news_keywords(): void
    {
        Http::preventStrayRequests();
        $categories = collect([
            'ekonomi' => 1,
            'pertanian' => 2,
            'umum' => 7,
        ]);

        $freshDate = now()->subDays(1)->toRfc2822String();
        $freshIso = now()->subHours(6)->toIso8601String();

        $sitemapIndex = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <sitemap><loc>https://wow.example/sitemap-web.xml</loc></sitemap>
  <sitemap><loc>https://wow.example/sitemap-news.xml</loc></sitemap>
</sitemapindex>
XML;

        $newsSitemap = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"
        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
  <url>
    <loc>https://wow.example/lokal/100/harga-lada-naik</loc>
    <news:news>
      <news:publication><news:name>Wow Babel</news:name></news:publication>
      <news:publication_date>{$freshIso}</news:publication_date>
      <news:title>Harga Lada Putih Petani Naik Tajam Jelang Akhir Tahun</news:title>
      <news:keywords>Bangka Barat, lada, petani</news:keywords>
    </news:news>
    <image:image><image:loc>https://cdn.wow.example/lada.jpg</image:loc></image:image>
  </url>
  <url>
    <loc>https://wow.example/tag/bangka-barat</loc>
    <news:news>
      <news:publication><news:name>Wow Babel</news:name></news:publication>
      <news:publication_date>{$freshIso}</news:publication_date>
      <news:title>Harga Komoditas Bangka Barat Terbaru</news:title>
    </news:news>
  </url>
</urlset>
XML;

        $rssWithMedia = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel>
  <item>
    <title>UMKM Bangka Barat Tembus Pasar Ekspor</title>
    <link>https://media.example/ekonomi/umkm-ekspor</link>
    <pubDate>{$freshDate}</pubDate>
    <description>Produk UMKM Bangka Barat mulai dikirim ke berbagai kota besar.</description>
    <media:content url="https://cdn.media.example/umkm.webp" medium="image" type="image/webp" />
  </item>
  <item>
    <title>Nelayan Parittiga Gelar Pasar Ikan Murah</title>
    <link>https://media.example/ekonomi/pasar-ikan</link>
    <pubDate>{$freshDate}</pubDate>
    <description>Warga antusias belanja ikan segar hasil tangkapan lokal.</description>
    <enclosure url="https://cdn.media.example/ikan.jpg" type="image/jpeg" length="12345" />
  </item>
</channel></rss>
XML;

        $ytAtom = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/">
  <entry>
    <title>Pertumbuhan Ekonomi Bangka Barat Triwulan III</title>
    <link rel="alternate" href="https://www.youtube.com/watch?v=xyz987" />
    <published>{$freshIso}</published>
    <author><name>BPS Babar</name></author>
    <media:group>
      <media:description>Rilis resmi ekonomi Kabupaten Bangka Barat.</media:description>
      <media:thumbnail url="https://i.ytimg.com/vi/xyz987/hqdefault.jpg" />
    </media:group>
  </entry>
</feed>
XML;

        Http::fake([
            'https://wow.example/sitemap.xml' => Http::response($sitemapIndex, 200),
            'https://wow.example/sitemap-news.xml' => Http::response($newsSitemap, 200),
            'https://media.example/feed/' => Http::response($rssWithMedia, 200),
            'https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdef123456' => Http::response($ytAtom, 200),
        ]);

        $fetcher = new NewsFetcher(static fn (): bool => true);

        $smResult = $fetcher->fetchSingleSource('Wow Babel', 'https://wow.example/sitemap.xml', $categories);
        $this->assertSame('ok', $smResult['status']);
        $this->assertCount(1, $smResult['items']);
        $this->assertSame('Bangka Barat', $smResult['items'][0]['region']);
        $this->assertSame($categories['pertanian'], $smResult['items'][0]['category_id']);
        $this->assertSame('https://cdn.wow.example/lada.jpg', $smResult['items'][0]['image_url']);
        $this->assertNull($smResult['items'][0]['summary']);

        $rssResult = $fetcher->fetchSingleSource('Media Test', 'https://media.example/feed/', $categories);
        $this->assertCount(2, $rssResult['items']);
        $this->assertSame('https://cdn.media.example/umkm.webp', $rssResult['items'][0]['image_url']);
        $this->assertSame('https://cdn.media.example/ikan.jpg', $rssResult['items'][1]['image_url']);

        $ytResult = $fetcher->fetchSingleSource('YouTube BPS', 'https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdef123456', $categories);
        $this->assertCount(1, $ytResult['items']);
        $this->assertSame('https://i.ytimg.com/vi/xyz987/hqdefault.jpg', $ytResult['items'][0]['image_url']);
    }

    public function test_enrich_items_extracts_json_ld_opengraph_drops_collection_crime_and_skips_antara(): void
    {
        Http::preventStrayRequests();
        $categories = collect([
            'ekonomi' => 1,
            'kesehatan' => 8,
            'umum' => 7,
        ]);

        $jsonLdHtml = '<html><head><script type="application/ld+json">'
            .json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'NewsArticle',
                'description' => 'Puskesmas Mentok memperluas layanan imunisasi dan gizi balita untuk menekan angka stunting di wilayah pesisir.',
                'image' => ['@type' => 'ImageObject', 'url' => 'https://cdn.rri.example/stunting.webp'],
            ])
            .'</script></head><body></body></html>';

        $ogHtml = '<html><head>'
            .'<meta property="og:description" content="Arus logistik barang di Bangka Barat berjalan lancar sepanjang akhir pekan." />'
            .'<meta property="og:image" content="https://cdn.portal.example/logistik.jpg" />'
            .'</head><body></body></html>';

        $collectionHtml = '<html><head><script type="application/ld+json">'
            .json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => 'Indeks Berita',
            ])
            .'</script></head><body></body></html>';

        $crimeRevealedHtml = '<html><head><meta property="og:description" content="Polres menetapkan dua tersangka kasus pencurian di Bangka Barat." /></head></html>';

        Http::fake([
            'https://rri.example/berita/10' => Http::response($jsonLdHtml, 200),
            'https://portal.example/berita/20' => Http::response($ogHtml, 200),
            'https://portal.example/berita/30' => Http::response($collectionHtml, 200),
            'https://portal.example/berita/40' => Http::response($crimeRevealedHtml, 200),
        ]);

        $items = [
            [
                'category_id' => $categories['umum'],
                'title' => 'Program Layanan Warga Mentok Diperluas',
                'url' => 'https://rri.example/berita/10',
                'source' => 'RRI',
                'region' => 'Mentok',
                'summary' => null,
                'image_url' => null,
            ],
            [
                'category_id' => $categories['ekonomi'],
                'title' => 'Kegiatan Distribusi Barang di Bangka Barat',
                'url' => 'https://portal.example/berita/20',
                'source' => 'Portal',
                'region' => 'Bangka Barat',
                'summary' => null,
                'image_url' => null,
            ],
            [
                'category_id' => $categories['umum'],
                'title' => 'Sorotan Peristiwa Bangka Barat Pekan Ini',
                'url' => 'https://portal.example/berita/30',
                'source' => 'Portal',
                'region' => 'Bangka Barat',
                'summary' => null,
                'image_url' => null,
            ],
            [
                'category_id' => $categories['umum'],
                'title' => 'Perkembangan Kasus Warga di Bangka Barat',
                'url' => 'https://portal.example/berita/40',
                'source' => 'Portal',
                'region' => 'Bangka Barat',
                'summary' => null,
                'image_url' => null,
            ],
            [
                'category_id' => $categories['ekonomi'],
                'title' => 'ANTARA Inflasi Bangka Barat Terkendali',
                'url' => 'https://babel.antaranews.com/berita/999/inflasi-babar',
                'source' => 'ANTARA Babel',
                'region' => 'Bangka Barat',
                'summary' => null,
                'image_url' => null,
            ],
            [
                'category_id' => $categories['ekonomi'],
                'title' => 'Google News Ekonomi Bangka Barat',
                'url' => 'https://news.google.com/rss/articles/CBMiAbc123',
                'source' => 'Google News',
                'region' => 'Bangka Barat',
                'summary' => null,
                'image_url' => null,
            ],
        ];

        $fetcher = new NewsFetcher(static fn (): bool => true);
        $enriched = $fetcher->enrichItems($items, $categories, 10);

        $this->assertCount(4, $enriched);

        // JSON-LD extracted & category upgraded from umum -> kesehatan
        $this->assertSame($categories['kesehatan'], $enriched[0]['category_id']);
        $this->assertStringContainsString('imunisasi', (string) $enriched[0]['summary']);
        $this->assertSame('https://cdn.rri.example/stunting.webp', $enriched[0]['image_url']);

        // OpenGraph fallback extracted
        $this->assertStringContainsString('logistik', (string) $enriched[1]['summary']);
        $this->assertSame('https://cdn.portal.example/logistik.jpg', $enriched[1]['image_url']);

        // CollectionPage & crime-revealed items dropped; ANTARA & Google News kept untouched
        $this->assertSame('https://babel.antaranews.com/berita/999/inflasi-babar', $enriched[2]['url']);
        $this->assertSame('https://news.google.com/rss/articles/CBMiAbc123', $enriched[3]['url']);

        Http::assertNotSent(static fn ($req) => str_contains($req->url(), 'antaranews.com'));
        Http::assertNotSent(static fn ($req) => str_contains($req->url(), 'news.google.com'));
    }

    public function test_youtube_data_api_v3_fetches_handle_videos_with_header_key(): void
    {
        Http::preventStrayRequests();
        $categories = collect(['ekonomi' => 1, 'umum' => 7]);
        $freshIso = now()->subDays(1)->toIso8601String();

        Http::fake([
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response([
                'items' => [
                    [
                        'snippet' => ['title' => 'BPS Kabupaten Bangka Barat'],
                        'contentDetails' => [
                            'relatedPlaylists' => ['uploads' => 'UUGAZVY1p74KlQbs1L1KhGtg'],
                        ],
                    ],
                ],
            ], 200),
            'https://www.googleapis.com/youtube/v3/playlistItems*' => Http::response([
                'items' => [
                    [
                        'snippet' => [
                            'title' => 'Rilis Berita Resmi Statistik Inflasi Bulanan',
                            'description' => 'Paparan perkembangan indeks harga konsumen dan inflasi daerah.',
                            'channelTitle' => 'BPS Kabupaten Bangka Barat',
                            'publishedAt' => $freshIso,
                            'resourceId' => ['videoId' => 'vid12345'],
                            'thumbnails' => [
                                'high' => ['url' => 'https://i.ytimg.com/vi/vid12345/hqdefault.jpg'],
                            ],
                        ],
                    ],
                    [
                        'snippet' => [
                            'title' => 'Private video',
                            'resourceId' => ['videoId' => 'priv999'],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $fetcher = new NewsFetcher(static fn (): bool => true, 'secret-yt-key');
        $result = $fetcher->fetchSingleSource('YouTube BPS', 'https://www.youtube.com/@bpskabupatenbangkabarat7352', $categories);

        $this->assertSame('ok', $result['status']);
        $this->assertCount(1, $result['items']);
        $this->assertSame('Bangka Barat', $result['items'][0]['region']);
        $this->assertSame($categories['ekonomi'], $result['items'][0]['category_id']);
        $this->assertSame('https://www.youtube.com/watch?v=vid12345', $result['items'][0]['url']);
        $this->assertSame('https://i.ytimg.com/vi/vid12345/hqdefault.jpg', $result['items'][0]['image_url']);

        Http::assertSent(static function (Request $req): bool {
            return $req->hasHeader('X-Goog-Api-Key', 'secret-yt-key')
                && ! str_contains($req->url(), 'secret-yt-key');
        });
    }

    public function test_youtube_api_falls_back_to_atom_and_hints_on_503_without_key(): void
    {
        Http::preventStrayRequests();
        $categories = collect(['ekonomi' => 1, 'umum' => 7]);
        $freshIso = now()->subDays(1)->toIso8601String();

        $ytAtom = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/">
  <entry>
    <title>Rilis Ekonomi Bangka Barat</title>
    <link rel="alternate" href="https://www.youtube.com/watch?v=fallback1" />
    <published>{$freshIso}</published>
    <author><name>BPS Babar</name></author>
  </entry>
</feed>
XML;

        Http::fake([
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response(['error' => 'quota'], 403),
            'https://www.youtube.com/@bpsbabar' => Http::response('<script>{"externalId":"UC1234567890abcdef"}</script>', 200),
            'https://www.youtube.com/feeds/videos.xml?channel_id=UC1234567890abcdef' => Http::response($ytAtom, 200),
            'https://www.youtube.com/feeds/videos.xml?channel_id=UC503test123456' => Http::response('Service Unavailable', 503),
        ]);

        $fetcherWithKey = new NewsFetcher(static fn (): bool => true, 'secret-yt-key');
        $fallbackResult = $fetcherWithKey->fetchSingleSource('YouTube BPS', 'https://www.youtube.com/@bpsbabar', $categories);
        $this->assertSame('ok', $fallbackResult['status']);
        $this->assertCount(1, $fallbackResult['items']);
        $this->assertSame('https://www.youtube.com/watch?v=fallback1', $fallbackResult['items'][0]['url']);

        $fetcherNoKey = new NewsFetcher(static fn (): bool => true, '');
        $hintResult = $fetcherNoKey->fetchSingleSource('YouTube Test', 'https://www.youtube.com/feeds/videos.xml?channel_id=UC503test123456', $categories);
        $this->assertSame('failed', $hintResult['status']);
        $this->assertStringContainsString('YOUTUBE_API_KEY', (string) $hintResult['error']);
    }

    public function test_parses_youtube_relative_dates_and_falls_back_to_yt_initial_data_on_503(): void
    {
        $now = now()->setTimezone('Asia/Jakarta');

        $this->assertSame(5, (int) round(NewsFetcher::parseYouTubeRelativeDate('5 mnt lalu', $now)?->diffInMinutes($now)));
        $this->assertSame(4, (int) round(NewsFetcher::parseYouTubeRelativeDate('4 jam lalu', $now)?->diffInHours($now)));
        $this->assertSame(1, (int) round(NewsFetcher::parseYouTubeRelativeDate('1 h lalu', $now)?->diffInDays($now)));
        $this->assertSame(21, (int) round(NewsFetcher::parseYouTubeRelativeDate('Streaming 3 mgg lalu', $now)?->diffInDays($now)));
        $this->assertSame(30, (int) round(NewsFetcher::parseYouTubeRelativeDate('Streaming 1 bln lalu', $now)?->diffInDays($now)));
        $this->assertSame(10, (int) round(NewsFetcher::parseYouTubeRelativeDate("10\xC2\xA0min ago", $now)?->diffInMinutes($now)));
        $this->assertSame(4, (int) round(NewsFetcher::parseYouTubeRelativeDate('4h ago', $now)?->diffInHours($now)));
        $this->assertSame(2, (int) round(NewsFetcher::parseYouTubeRelativeDate('2d ago', $now)?->diffInDays($now)));
        $this->assertSame(7, (int) round(NewsFetcher::parseYouTubeRelativeDate('1w ago', $now)?->diffInDays($now)));
        $this->assertNull(NewsFetcher::parseYouTubeRelativeDate('Scheduled live', $now));

        Http::preventStrayRequests();
        $categories = collect(['ekonomi' => 1, 'umum' => 7]);
        $ytData = [
            'metadata' => [
                'channelMetadataRenderer' => [
                    'title' => 'Bangka Pos Official',
                    'externalId' => 'UCSqLcfXiAZs6rGMqAgkxZlQ',
                ],
            ],
            'contents' => [
                'items' => [
                    [
                        'lockupViewModel' => [
                            'contentId' => 'abc123DEF45',
                            'contentType' => 'LOCKUP_CONTENT_TYPE_VIDEO',
                            'metadata' => [
                                'lockupMetadataViewModel' => [
                                    'title' => ['content' => 'Arus Pelabuhan Tanjung Kalian Mentok Naik'],
                                    'metadata' => [
                                        'contentMetadataViewModel' => [
                                            'metadataRows' => [
                                                ['metadataParts' => [['text' => ['content' => '120']]]],
                                                ['metadataParts' => [['text' => ['content' => '2 jam lalu']]]],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                    [
                        'lockupViewModel' => [
                            'contentId' => 'old123DEF45',
                            'contentType' => 'LOCKUP_CONTENT_TYPE_VIDEO',
                            'metadata' => [
                                'lockupMetadataViewModel' => [
                                    'title' => ['content' => 'Video Lama Bangka Barat Bulan Lalu'],
                                    'metadata' => [
                                        'contentMetadataViewModel' => [
                                            'metadataRows' => [
                                                ['metadataParts' => [['text' => ['content' => 'Streaming 1 bln lalu']]]],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
        $ytHtml = '<script>var ytInitialData = '.json_encode($ytData).';</script>';

        Http::fake([
            'https://www.youtube.com/@BangkaposOfficial/videos' => Http::response($ytHtml, 200),
            'https://www.youtube.com/feeds/videos.xml?channel_id=UCSqLcfXiAZs6rGMqAgkxZlQ' => Http::response('Service Unavailable', 503),
        ]);

        $fetcher = new NewsFetcher(static fn (): bool => true, '');
        $res = $fetcher->fetchSingleSource('Bangkapos YT', 'https://www.youtube.com/@BangkaposOfficial/videos', $categories);

        $this->assertSame('ok', $res['status']);
        $this->assertCount(1, $res['items']);
        $this->assertSame('Mentok', $res['items'][0]['region']);
        $this->assertSame($categories['ekonomi'], $res['items'][0]['category_id']);
        $this->assertSame('https://www.youtube.com/watch?v=abc123DEF45', $res['items'][0]['url']);
        $this->assertSame('https://i.ytimg.com/vi/abc123DEF45/hqdefault.jpg', $res['items'][0]['image_url']);
    }
}
