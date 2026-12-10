<?php

namespace App\Console\Commands;

use App\Models\News;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ArchiveOldNews extends Command
{
    protected $signature = 'news:archive {--days=7} {--chunk=500}';

    protected $description = 'Pindahkan berita yang telah lewat 7 hari dari tabel news ke news_archives';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);
        $chunk = max(1, (int) $this->option('chunk'));
        $moved = 0;

        do {
            $ids = News::query()
                ->where('published_at', '<', $cutoff)
                ->orderBy('id')
                ->limit($chunk)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            DB::transaction(function () use ($ids, &$moved): void {
                $placeholders = implode(',', array_fill(0, $ids->count(), '?'));
                $driver = DB::getDriverName();
                $insertKeyword = in_array($driver, ['mysql', 'mariadb'], true) ? 'INSERT IGNORE INTO' : 'INSERT OR IGNORE INTO';
                $nowSql = in_array($driver, ['mysql', 'mariadb'], true) ? 'NOW()' : 'CURRENT_TIMESTAMP';

                DB::statement(
                    "{$insertKeyword} news_archives
                       (id, news_category_id, title, url, url_hash, title_hash, source, region,
                        summary, image_url, published_at, fetched_at, created_at, updated_at, archived_at)
                     SELECT id, news_category_id, title, url, url_hash, title_hash, source, region,
                            summary, image_url, published_at, fetched_at, created_at, updated_at, {$nowSql}
                     FROM news WHERE id IN ({$placeholders})",
                    $ids->all()
                );

                $moved += News::whereIn('id', $ids)->delete();
            });

            usleep(200_000);
        } while (true);

        $this->info("Diarsipkan: {$moved} berita");

        return self::SUCCESS;
    }
}
