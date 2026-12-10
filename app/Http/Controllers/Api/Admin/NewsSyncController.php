<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\News;
use App\Models\NewsArchive;
use App\Models\NewsSyncLog;
use App\Support\ActivityLogger;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class NewsSyncController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis'), 403);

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
        abort_unless($request->user()->isAdminOfTeam('nerwilis'), 403);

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
        abort_unless($request->user()->isAdminOfTeam('nerwilis'), 403);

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
}
