<?php

namespace App\Services;

use App\Models\News;
use App\Models\NewsArchive;
use Carbon\Carbon;

class NewsPersister
{
    /**
     * Saring item yang benar-benar baru sebelum pengayaan HTML / klasifikasi AI
     * agar tidak membuang kuota request pada berita duplikat atau tidak valid.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function filterNewItems(array $items, int $maxAgeDays = 30): array
    {
        $now = now();
        $maxAgeCutoff = $now->copy()->subDays(max(1, $maxAgeDays));

        $seenUrlHashes = [];
        $seenTitleHashes = [];
        $candidates = [];

        foreach ($items as $item) {
            $title = NewsFetcher::cleanText((string) ($item['title'] ?? ''));
            $rawUrl = trim((string) ($item['url'] ?? ''));

            if ($title === '' || $rawUrl === '' || NewsFetcher::isNoiseTitle($title) || NewsFetcher::isTopicOrIndexUrl($rawUrl)) {
                continue;
            }

            $summary = isset($item['summary']) ? NewsFetcher::cleanText((string) $item['summary']) : '';
            if (NewsFetcher::isCrimeNews($title.' '.$summary)) {
                continue;
            }

            $publishedAt = $this->parsePublishedAt($item['published_at'] ?? null, $now);
            if ($publishedAt->lt($maxAgeCutoff)) {
                continue;
            }

            $url = NewsFetcher::normalizeUrl($rawUrl);
            $urlHash = hash('sha256', $url);
            $titleHash = NewsFetcher::computeTitleHash($title);

            if (isset($seenUrlHashes[$urlHash]) || isset($seenTitleHashes[$titleHash])) {
                continue;
            }

            $seenUrlHashes[$urlHash] = true;
            $seenTitleHashes[$titleHash] = true;

            $candidates[] = [
                'url_hash' => $urlHash,
                'title_hash' => $titleHash,
                'item' => $item,
            ];
        }

        if ($candidates === []) {
            return [];
        }

        $existingUrlHashes = $this->findExistingHashes('url_hash', array_column($candidates, 'url_hash'));
        $existingTitleHashes = $this->findExistingHashes('title_hash', array_column($candidates, 'title_hash'));

        $fresh = [];
        foreach ($candidates as $candidate) {
            if (isset($existingUrlHashes[$candidate['url_hash']]) || isset($existingTitleHashes[$candidate['title_hash']])) {
                continue;
            }
            $fresh[] = $candidate['item'];
        }

        return $fresh;
    }

    /**
     * Simpan berita dengan deduplikasi lintas tabel (news + news_archives)
     * dan pemisahan otomatis berita aktif vs arsip berdasarkan umur.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{fetched: int, inserted: int, archived: int, skipped: int}
     */
    public function persist(array $items, int $activeDays = 7, int $maxAgeDays = 30): array
    {
        $now = now();
        $activeCutoff = $now->copy()->subDays(max(1, $activeDays));
        $maxAgeCutoff = $now->copy()->subDays(max($activeDays, $maxAgeDays));

        $seenUrlHashes = [];
        $seenTitleHashes = [];
        $candidates = [];
        $skipped = 0;

        foreach ($items as $item) {
            $title = NewsFetcher::cleanText((string) ($item['title'] ?? ''));
            $rawUrl = trim((string) ($item['url'] ?? ''));

            if ($title === '' || $rawUrl === '' || NewsFetcher::isNoiseTitle($title) || NewsFetcher::isTopicOrIndexUrl($rawUrl)) {
                $skipped++;

                continue;
            }

            $summary = isset($item['summary']) ? NewsFetcher::cleanText((string) $item['summary']) : '';
            if (NewsFetcher::isCrimeNews($title.' '.$summary)) {
                $skipped++;

                continue;
            }

            $publishedAt = $this->parsePublishedAt($item['published_at'] ?? null, $now);
            if ($publishedAt->lt($maxAgeCutoff)) {
                $skipped++;

                continue;
            }

            $url = NewsFetcher::normalizeUrl($rawUrl);
            $urlHash = hash('sha256', $url);
            $titleHash = NewsFetcher::computeTitleHash($title);

            if (isset($seenUrlHashes[$urlHash]) || isset($seenTitleHashes[$titleHash])) {
                $skipped++;

                continue;
            }

            $seenUrlHashes[$urlHash] = true;
            $seenTitleHashes[$titleHash] = true;

            $candidates[] = [
                'news_category_id' => $item['news_category_id'] ?? $item['category_id'] ?? null,
                'title' => mb_substr($title, 0, 300),
                'url' => mb_substr($url, 0, 1000),
                'url_hash' => $urlHash,
                'title_hash' => $titleHash,
                'source' => mb_substr(trim((string) ($item['source'] ?? 'RSS')) ?: 'RSS', 0, 100),
                'region' => ! empty($item['region']) ? mb_substr(trim((string) $item['region']), 0, 60) : 'Bangka Barat',
                'summary' => $summary !== '' ? mb_substr($summary, 0, 2000) : null,
                'image_url' => ! empty($item['image_url']) ? mb_substr(trim((string) $item['image_url']), 0, 1000) : null,
                'published_at' => $publishedAt,
                'fetched_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($candidates === []) {
            return [
                'fetched' => count($items),
                'inserted' => 0,
                'archived' => 0,
                'skipped' => $skipped,
            ];
        }

        $existingUrlHashes = $this->findExistingHashes('url_hash', array_column($candidates, 'url_hash'));
        $existingTitleHashes = $this->findExistingHashes('title_hash', array_column($candidates, 'title_hash'));

        $activeRows = [];
        $archiveRows = [];

        foreach ($candidates as $row) {
            if (isset($existingUrlHashes[$row['url_hash']]) || isset($existingTitleHashes[$row['title_hash']])) {
                $skipped++;

                continue;
            }

            if ($row['published_at']->gte($activeCutoff)) {
                $activeRows[] = $row;
            } else {
                $row['archived_at'] = $now;
                $archiveRows[] = $row;
            }
        }

        $inserted = 0;
        foreach (array_chunk($activeRows, 100) as $chunk) {
            $inserted += News::insertOrIgnore($chunk);
        }

        $archived = 0;
        foreach (array_chunk($archiveRows, 100) as $chunk) {
            $archived += NewsArchive::insertOrIgnore($chunk);
        }

        $skipped += max(0, count($activeRows) - $inserted) + max(0, count($archiveRows) - $archived);

        return [
            'fetched' => count($items),
            'inserted' => $inserted,
            'archived' => $archived,
            'skipped' => $skipped,
        ];
    }

    /**
     * @param  array<int, string>  $hashes
     * @return array<string, bool>
     */
    private function findExistingHashes(string $column, array $hashes): array
    {
        $found = [];
        $unique = array_values(array_unique($hashes));

        foreach (array_chunk($unique, 200) as $chunk) {
            foreach (News::query()->whereIn($column, $chunk)->pluck($column) as $hash) {
                $found[(string) $hash] = true;
            }
            foreach (NewsArchive::query()->whereIn($column, $chunk)->pluck($column) as $hash) {
                $found[(string) $hash] = true;
            }
        }

        return $found;
    }

    private function parsePublishedAt(mixed $raw, Carbon $fallback): Carbon
    {
        if ($raw instanceof Carbon) {
            return $raw->copy()->setTimezone(config('app.timezone', 'Asia/Jakarta'));
        }

        if ($raw instanceof \DateTimeInterface) {
            return Carbon::instance($raw)->setTimezone(config('app.timezone', 'Asia/Jakarta'));
        }

        $str = trim((string) $raw);
        if ($str === '') {
            return $fallback->copy();
        }

        try {
            return Carbon::parse($str)->setTimezone(config('app.timezone', 'Asia/Jakarta'));
        } catch (\Throwable) {
            return $fallback->copy();
        }
    }
}
