<?php

namespace App\Console\Commands;

use App\Models\NewsCategory;
use App\Models\NewsSyncLog;
use App\Services\NewsAiClassifier;
use App\Services\NewsFetcher;
use App\Services\NewsPersister;
use Illuminate\Console\Command;

class SyncNerwilisNews extends Command
{
    protected $signature = 'news:sync {--trigger=schedule}';

    protected $description = 'Sinkronisasi berita regional Bangka Barat untuk Nerwilis';

    public function handle(NewsFetcher $fetcher, NewsPersister $persister, NewsAiClassifier $aiClassifier): int
    {
        $log = NewsSyncLog::create([
            'started_at' => now(),
            'trigger' => mb_substr((string) $this->option('trigger'), 0, 20),
            'status' => 'running',
        ]);

        try {
            $fetchedItems = $fetcher->fetch();
            $fetchedCount = count($fetchedItems);
            $newItems = $persister->filterNewItems($fetchedItems);

            NewsCategory::ensureDefaults();
            $categories = NewsCategory::pluck('id', 'slug');

            $enrichedItems = $fetcher->enrichItems($newItems, $categories, 15);
            $aiResult = $aiClassifier->classifyBatch($enrichedItems, $categories);
            $stats = $persister->persist($aiResult['items']);
            $totalSkipped = max(0, $fetchedCount - $stats['inserted'] - $stats['archived']);

            $log->update([
                'fetched' => $fetchedCount,
                'inserted' => $stats['inserted'],
                'skipped' => $totalSkipped,
                'status' => 'success',
                'finished_at' => now(),
            ]);

            $modeLabel = 'Mode Rule-Based V2';
            if ($aiResult['used']) {
                $modeLabel = "AI Lapis 2 aktif, {$aiResult['rejected']} disaring";
            } elseif ($aiResult['fallback']) {
                $modeLabel = 'AI fallback ke Rule-Based V2';
            }

            $this->info(
                "Sinkronisasi selesai: {$stats['inserted']} baru, {$stats['archived']} diarsipkan, {$totalSkipped} dilewati dari {$fetchedCount} berita ({$modeLabel})."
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
