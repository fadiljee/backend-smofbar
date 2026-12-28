<?php

namespace App\Console\Commands;

use App\Models\NewsSyncLog;
use App\Services\NewsFetcher;
use App\Services\NewsPersister;
use Illuminate\Console\Command;

class SyncNerwilisNews extends Command
{
    protected $signature = 'news:sync {--trigger=schedule}';

    protected $description = 'Sinkronisasi berita regional Bangka Barat untuk Nerwilis';

    public function handle(NewsFetcher $fetcher, NewsPersister $persister): int
    {
        $log = NewsSyncLog::create([
            'started_at' => now(),
            'trigger' => mb_substr((string) $this->option('trigger'), 0, 20),
            'status' => 'running',
        ]);

        try {
            $items = $fetcher->fetch();
            $stats = $persister->persist($items);

            $log->update([
                'fetched' => $stats['fetched'],
                'inserted' => $stats['inserted'],
                'skipped' => $stats['skipped'],
                'status' => 'success',
                'finished_at' => now(),
            ]);

            $this->info(
                "Sinkronisasi selesai: {$stats['inserted']} baru, {$stats['archived']} diarsipkan, {$stats['skipped']} dilewati dari {$stats['fetched']} berita."
            );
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
