<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\News;
use App\Models\NewsArchive;
use App\Models\NewsCategory;
use App\Models\NewsSource;
use App\Models\NewsSyncLog;
use App\Services\NewsAiClassifier;
use App\Services\NewsPersister;
use App\Support\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class NewsSyncController extends Controller
{
    public function index(Request $request, NewsAiClassifier $aiClassifier): JsonResponse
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
                'ai_classifier' => [
                    'enabled' => $aiClassifier->isConfigured(),
                    'provider' => $aiClassifier->provider(),
                    'model' => $aiClassifier->model(),
                ],
            ],
            'logs' => $logs,
        ]);
    }

    public function runSync(Request $request, NewsAiClassifier $aiClassifier): JsonResponse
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
                'ai_classifier' => [
                    'enabled' => $aiClassifier->isConfigured(),
                    'provider' => $aiClassifier->provider(),
                    'model' => $aiClassifier->model(),
                ],
            ],
        ], $exitCode === 0 ? 200 : 500);
    }

    public function runArchive(Request $request, NewsAiClassifier $aiClassifier): JsonResponse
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
                'ai_classifier' => [
                    'enabled' => $aiClassifier->isConfigured(),
                    'provider' => $aiClassifier->provider(),
                    'model' => $aiClassifier->model(),
                ],
            ],
        ], $exitCode === 0 ? 200 : 500);
    }

    /**
     * Uji koneksi API key dan model AI Lapis 2 dari panel Admin.
     */
    public function testAi(Request $request, NewsAiClassifier $aiClassifier): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis') || $request->user()->isAdminOfTeam('sosial'), 403);

        return response()->json([
            'data' => $aiClassifier->testConnection(),
        ]);
    }

    /**
     * Kirim daftar sumber aktif ke worker sinkronisasi (autentikasi X-Sync-Token).
     */
    public function syncConfig(Request $request): JsonResponse
    {
        $this->assertValidSyncToken($request);

        $sources = NewsSource::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'url', 'type']);

        return response()->json([
            'data' => $sources,
        ]);
    }

    /**
     * Terima push berita dari worker / GitHub Actions saat outbound RSS server diblokir firewall.
     */
    public function ingest(Request $request, NewsPersister $persister, NewsAiClassifier $aiClassifier): JsonResponse
    {
        $this->assertValidSyncToken($request);

        $data = $request->validate([
            'trigger' => ['nullable', 'string', 'max:40'],
            'ai_classified' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'max:300'],
            'items.*.title' => ['required', 'string', 'max:300'],
            'items.*.url' => ['required', 'url:http,https', 'max:1000'],
            'items.*.source' => ['nullable', 'string', 'max:100'],
            'items.*.region' => ['nullable', 'string', 'max:100'],
            'items.*.category_slug' => ['nullable', 'string', 'max:60'],
            'items.*.summary' => ['nullable', 'string', 'max:2000'],
            'items.*.image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'items.*.published_at' => ['nullable', 'string', 'max:64'],
            'source_reports' => ['sometimes', 'array', 'max:100'],
            'source_reports.*.source_id' => ['required_with:source_reports', 'integer', 'min:1'],
            'source_reports.*.status' => ['required_with:source_reports', Rule::in(['ok', 'empty', 'failed'])],
            'source_reports.*.items_count' => ['nullable', 'integer', 'min:0'],
            'source_reports.*.error' => ['nullable', 'string', 'max:250'],
        ]);

        $trigger = mb_substr(trim((string) ($data['trigger'] ?? 'github-actions')) ?: 'github-actions', 0, 20);
        $log = NewsSyncLog::create([
            'started_at' => now(),
            'trigger' => $trigger,
            'status' => 'running',
        ]);

        try {
            NewsCategory::ensureDefaults();
            $categories = NewsCategory::pluck('id', 'slug');
            $fallbackCategoryId = $categories->get('umum') ?? $categories->first();

            $normalizedItems = [];
            foreach ($data['items'] as $item) {
                $slug = Str::slug((string) ($item['category_slug'] ?? 'umum'));
                $normalizedItems[] = [
                    'news_category_id' => $categories->get($slug) ?? $fallbackCategoryId,
                    'title' => (string) $item['title'],
                    'url' => (string) $item['url'],
                    'source' => (string) ($item['source'] ?? 'RSS'),
                    'region' => (string) ($item['region'] ?? 'Bangka Barat'),
                    'summary' => $item['summary'] ?? null,
                    'image_url' => $item['image_url'] ?? null,
                    'published_at' => $item['published_at'] ?? null,
                ];
            }

            $fetchedCount = count($data['items']);
            $newItems = $persister->filterNewItems($normalizedItems);

            if (! ($data['ai_classified'] ?? false) && $newItems !== [] && $aiClassifier->isConfigured()) {
                $aiResult = $aiClassifier->classifyBatch($newItems, $categories);
                $itemsToPersist = $aiResult['items'];
            } else {
                $itemsToPersist = $newItems;
            }

            $stats = $persister->persist($itemsToPersist);
            $totalSkipped = max(0, $fetchedCount - $stats['inserted'] - $stats['archived']);

            if (! empty($data['source_reports'])) {
                $now = now();
                foreach ($data['source_reports'] as $report) {
                    NewsSource::query()
                        ->whereKey((int) $report['source_id'])
                        ->update([
                            'last_fetched_at' => $now,
                            'last_status' => (string) $report['status'],
                            'last_items_count' => max(0, (int) ($report['items_count'] ?? 0)),
                            'last_error' => ! empty($report['error']) ? mb_substr((string) $report['error'], 0, 250) : null,
                        ]);
                }
            }

            $log->update([
                'fetched' => $fetchedCount,
                'inserted' => $stats['inserted'],
                'skipped' => $totalSkipped,
                'status' => 'success',
                'finished_at' => now(),
            ]);

            return response()->json([
                'message' => "Ingest selesai: {$stats['inserted']} baru, {$stats['archived']} diarsipkan dari {$fetchedCount} berita.",
                'fetched' => $fetchedCount,
                'inserted' => $stats['inserted'],
                'archived' => $stats['archived'],
                'skipped' => $totalSkipped,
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

    private function assertValidSyncToken(Request $request): void
    {
        $expected = trim((string) config('services.news_ingest.token', ''));
        $provided = trim((string) $request->header('X-Sync-Token', ''));

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            abort(403, 'Token sinkronisasi tidak valid.');
        }
    }
}
