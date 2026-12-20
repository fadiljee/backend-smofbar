<?php

namespace Tests\Unit;

use App\Services\NewsFetcher;
use PHPUnit\Framework\TestCase;

class NewsFetcherTest extends TestCase
{
    public function test_detects_bangka_barat_regions(): void
    {
        $fetcher = new NewsFetcher;

        $this->assertSame('Mentok', $fetcher->detectRegion('Harga beras di Kota Mentok stabil'));
        $this->assertSame('Parittiga', $fetcher->detectRegion('Nelayan Parittiga menggelar syukuran laut'));
        $this->assertSame('Bangka Barat', $fetcher->detectRegion('BPS Bangka Barat merilis angka inflasi'));
        $this->assertNull($fetcher->detectRegion('Berita nasional dari Jakarta hari ini'));
    }

    public function test_classifies_news_categories(): void
    {
        $fetcher = new NewsFetcher;

        $this->assertSame('pertambangan', $fetcher->classifyCategory('Produksi timah di Bangka Barat meningkat'));
        $this->assertSame('pertanian', $fetcher->classifyCategory('Petani lada dan sawit panen raya'));
        $this->assertSame('perikanan', $fetcher->classifyCategory('Hasil tangkapan nelayan melimpah'));
        $this->assertSame('ekonomi', $fetcher->classifyCategory('Inflasi daerah terkendali'));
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
}
