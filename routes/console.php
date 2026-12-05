<?php

use App\Models\ImportBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Schedule::command('news:sync')->dailyAt('07:00')->withoutOverlapping();
Schedule::command('news:archive --months=12')->monthlyOn(1, '02:00')->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('auth:clear-resets')->daily();

Schedule::call(function (): void {
    DB::table('news_sync_logs')->where('started_at', '<', now()->subDays(90))->delete();

    // File kredensial yang tidak pernah diunduh: hapus setelah 24 jam
    ImportBatch::query()
        ->whereNotNull('credentials_path')
        ->where('applied_at', '<', now()->subDay())
        ->each(function (ImportBatch $batch): void {
            Storage::delete($batch->credentials_path);
            $batch->update(['credentials_path' => null]);
        });
})->daily();

Schedule::call(function (): void {
    DB::table('activity_logs')->where('created_at', '<', now()->subMonths(24))->delete();
})->monthly();
