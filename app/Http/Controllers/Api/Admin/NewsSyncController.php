<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\News;
use App\Models\NewsArchive;
use App\Models\NewsCategory;
use App\Models\NewsSyncLog;
use App\Services\NewsFetcher;
use App\Support\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;

class NewsSyncController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis') || $request->user()->isAdminOfTeam('sosial'), 403);

        $perPage = max(1, min((int) $request->integer('per_page', 15), 50));

        $query = NewsSyncLog::query()->orderByDesc('started_at');

        if ($request->filled('status')) {
            $query->where('status', trim((string) $request->string('status')));
        }

        if ($request->filled('trigger')) {
            $query->where('trigger', trim((string) $request->string('trigger')));
        }

        if ($request->filled('date_from')) {
            try {
                $query->where('started_at', '>=', Carbon::parse((string) $request->string('date_from'))->startOfDay());
            } catch (\Throwable) {
            }
        }

        if ($request->filled('date_to')) {
            try {
                $query->where('started_at', '<=', Carbon::parse((string) $request->string('date_to'))->endOfDay());
            } catch (\Throwable) {
            }
        }

        if ($request->filled('q')) {
            $q = '%'.trim((string) $request->string('q')).'%';
            $query->where(function ($sub) use ($q): void {
                $sub->where('trigger', 'like', $q)
                    ->orWhere('status', 'like', $q)
                    ->orWhere('error', 'like', $q);
            });
        }

        $logs = $query->paginate($perPage);

        return response()->json([
            'summary' => [
                'active_news_count' => News::count(),
                'archived_news_count' => NewsArchive::count(),
                'last_sync' => NewsSyncLog::query()->orderByDesc('started_at')->first(),
            ],
            'logs' => $logs,
        ]);
    }

    public function runSync(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis') || $request->user()->isAdminOfTeam('sosial'), 403);

        $exitCode = Artisan::call('news:sync', ['--trigger' => 'manual']);
        $output = trim(Artisan::output());

        ActivityLogger::log('news.manual_sync', null, [
            'exit_code' => $exitCode,
            'output' => $output,
        ]);

        return response()->json([
            'message' => $output !== '' ? $output : 'Sinkronisasi berita selesai.',
            'exit_code' => $exitCode,
            'summary' => [
                'active_news_count' => News::count(),
                'archived_news_count' => NewsArchive::count(),
                'last_sync' => NewsSyncLog::query()->orderByDesc('started_at')->first(),
            ],
        ], $exitCode === 0 ? 200 : 500);
    }

    public function runArchive(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis') || $request->user()->isAdminOfTeam('sosial'), 403);

        $days = max(1, min((int) $request->integer('days', 7), 3650));
        $exitCode = Artisan::call('news:archive', ['--days' => $days]);
        $output = trim(Artisan::output());

        ActivityLogger::log('news.manual_archive', null, [
            'days' => $days,
            'exit_code' => $exitCode,
            'output' => $output,
        ]);

        return response()->json([
            'message' => $output !== '' ? $output : 'Pengarsipan berita selesai.',
            'exit_code' => $exitCode,
            'summary' => [
                'active_news_count' => News::count(),
                'archived_news_count' => NewsArchive::count(),
                'last_sync' => NewsSyncLog::query()->orderByDesc('started_at')->first(),
            ],
        ], $exitCode === 0 ? 200 : 500);
    }

    /**
     * Terima push berita dari GitHub Actions saat outbound RSS server diblokir firewall.
     */
    public function ingest(Request $request): JsonResponse
    {
        $expected = trim((string) config('services.news_ingest.token', ''));
        $provided = trim((string) $request->header('X-Sync-Token', ''));

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            abort(403, 'Token sinkronisasi tidak valid.');
        }

        $data = $request->validate([
            'trigger' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'max:300'],
            'items.*.title' => ['required', 'string', 'max:300'],
            'items.*.url' => ['required', 'url:http,https', 'max:1000'],
            'items.*.source' => ['nullable', 'string', 'max:100'],
            'items.*.region' => ['nullable', 'string', 'max:100'],
            'items.*.category_slug' => ['nullable', 'string', 'max:60'],
            'items.*.summary' => ['nullable', 'string', 'max:2000'],
            'items.*.image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'items.*.published_at' => ['nullable', 'string', 'max:64'],
        ]);

        $trigger = trim((string) ($data['trigger'] ?? 'github-actions')) ?: 'github-actions';
        $log = NewsSyncLog::create([
            'started_at' => now(),
            'trigger' => $trigger,
            'status' => 'running',
        ]);

        try {
            NewsCategory::ensureDefaults();
            $categories = NewsCategory::pluck('id', 'slug');
            $fallbackCategoryId = $categories->get('umum') ?? $categories->first();
            $now = now();
            $rows = [];

            foreach ($data['items'] as $item) {
                $title = trim((string) $item['title']);
                $summary = isset($item['summary']) ? trim((string) $item['summary']) : null;
                if ($title === '' || NewsFetcher::isCrimeNews($title.' '.($summary ?? ''))) {
                    continue;
                }

                $url = trim((string) $item['url']);
                $slug = Str::slug((string) ($item['category_slug'] ?? 'umum'));
                $categoryId = $categories->get($slug) ?? $fallbackCategoryId;

                try {
                    $publishedAt = ! empty($item['published_at'])
                        ? Carbon::parse((string) $item['published_at'])
                        : $now;
                } catch (\Throwable) {
                    $publishedAt = $now;
                }

                $rows[] = [
                    'news_category_id' => $categoryId,
                    'title' => mb_substr($title, 0, 300),
                    'url' => $url,
                    'url_hash' => hash('sha256', $url),
                    'title_hash' => hash('sha256', (string) Str::of($title)->lower()->squish()),
                    'source' => mb_substr(trim((string) ($item['source'] ?? 'RSS')) ?: 'RSS', 0, 100),
                    'region' => ! empty($item['region']) ? mb_substr(trim((string) $item['region']), 0, 100) : 'Bangka Barat',
                    'summary' => $summary !== '' ? $summary : null,
                    'image_url' => ! empty($item['image_url']) ? trim((string) $item['image_url']) : null,
                    'published_at' => $publishedAt,
                    'fetched_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $inserted = 0;
            foreach (array_chunk($rows, 100) as $chunk) {
                $inserted += News::insertOrIgnore($chunk);
            }

            $fetchedCount = count($rows);
            $log->update([
                'fetched' => $fetchedCount,
                'inserted' => $inserted,
                'skipped' => max(0, $fetchedCount - $inserted),
                'status' => 'success',
                'finished_at' => now(),
            ]);

            return response()->json([
                'message' => "Ingest selesai: {$inserted} baru dari {$fetchedCount} berita.",
                'fetched' => $fetchedCount,
                'inserted' => $inserted,
                'skipped' => max(0, $fetchedCount - $inserted),
            ]);
        } catch (\Throwable $e) {
            $log->update([
                'status' => 'failed',
                'error' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            return response()->json([
                'message' => 'Ingest berita gagal: '.$e->getMessage(),
            ], 500);
        }
    }
}
