<?php

namespace App\Console\Commands;

use App\Models\News;
use App\Models\NewsSyncLog;
use App\Services\NewsFetcher;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SyncNerwilisNews extends Command
{
    protected $signature = 'news:sync {--trigger=schedule}';

    protected $description = 'Sinkronisasi berita regional Bangka Barat untuk Nerwilis';

    public function handle(NewsFetcher $fetcher): int
    {
        $log = NewsSyncLog::create([
            'started_at' => now(),
            'trigger' => (string) $this->option('trigger'),
            'status' => 'running',
        ]);

        try {
            $items = $fetcher->fetch();
            $inserted = 0;

            foreach (array_chunk($items, 100) as $chunk) {
                $now = now();
                $rows = array_map(fn (array $i) => [
                    'news_category_id' => $i['category_id'] ?? null,
                    'title' => mb_substr($i['title'], 0, 300),
                    'url' => $i['url'],
                    'url_hash' => hash('sha256', $i['url']),
                    'title_hash' => hash('sha256', (string) Str::of($i['title'])->lower()->squish()),
                    'source' => mb_substr((string) ($i['source'] ?? 'RSS'), 0, 100),
                    'region' => $i['region'] ?? null,
                    'summary' => $i['summary'] ?? null,
                    'image_url' => $i['image_url'] ?? null,
                    'published_at' => $i['published_at'],
                    'fetched_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk);

                $inserted += News::insertOrIgnore($rows);
            }

            $log->update([
                'fetched' => count($items),
                'inserted' => $inserted,
                'skipped' => count($items) - $inserted,
                'status' => 'success',
                'finished_at' => now(),
            ]);

            $this->info("Sinkronisasi selesai: {$inserted} baru dari ".count($items).' berita.');
        } catch (\Throwable $e) {
            $log->update([
                'status' => 'failed',
                'error' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            $this->error('Sinkronisasi gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
