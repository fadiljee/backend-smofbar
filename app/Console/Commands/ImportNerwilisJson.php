<?php

namespace App\Console\Commands;

use App\Models\News;
use App\Models\NewsCategory;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class ImportNerwilisJson extends Command
{
    protected $signature = 'news:import-json {path : Path file nerwilis-news.json}';

    protected $description = 'Impor sekali data berita lama dari file nerwilis-news.json';

    public function handle(): int
    {
        $path = (string) $this->argument('path');

        if (! is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            $this->error('Format JSON tidak valid.');

            return self::FAILURE;
        }

        $items = $decoded['items'] ?? $decoded['news'] ?? $decoded;
        if (! is_array($items)) {
            $this->error('Daftar berita tidak ditemukan di dalam JSON.');

            return self::FAILURE;
        }

        $categories = NewsCategory::pluck('id', 'slug');
        $inserted = 0;

        foreach (array_chunk($items, 100) as $chunk) {
            $now = now();
            $rows = [];

            foreach ($chunk as $i) {
                $title = trim((string) ($i['title'] ?? ''));
                $url = trim((string) ($i['url'] ?? $i['link'] ?? ''));
                if ($title === '' || $url === '') {
                    continue;
                }

                $slug = Str::slug((string) ($i['category'] ?? 'umum'));
                $publishedAt = isset($i['published_at']) || isset($i['pubDate'])
                    ? Carbon::parse((string) ($i['published_at'] ?? $i['pubDate']))
                    : $now;

                $rows[] = [
                    'news_category_id' => $categories[$slug] ?? $categories['umum'] ?? null,
                    'title' => mb_substr($title, 0, 300),
                    'url' => $url,
                    'url_hash' => hash('sha256', $url),
                    'title_hash' => hash('sha256', (string) Str::of($title)->lower()->squish()),
                    'source' => mb_substr((string) ($i['source'] ?? 'Import JSON'), 0, 100),
                    'region' => $i['region'] ?? null,
                    'summary' => $i['summary'] ?? $i['description'] ?? null,
                    'image_url' => $i['image_url'] ?? $i['image'] ?? null,
                    'published_at' => $publishedAt,
                    'fetched_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows) {
                $inserted += News::insertOrIgnore($rows);
            }
        }

        $this->info("Impor selesai: {$inserted} berita ditambahkan.");

        return self::SUCCESS;
    }
}
