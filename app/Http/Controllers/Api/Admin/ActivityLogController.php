<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->is_super_admin || $request->user()->is_head, 403);

        $perPage = max(1, min((int) $request->integer('per_page', 20), 100));
        $search = trim((string) $request->query('q', ''));
        $action = trim((string) $request->query('action', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $logs = ActivityLog::query()
            ->with('user.employee:id,nip,name')
            ->when($action !== '', fn ($q) => $q->where('action', $action))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', (int) $request->integer('user_id')))
            ->when($dateFrom !== '', fn ($q) => $q->where('created_at', '>=', $dateFrom . ' 00:00:00'))
            ->when($dateTo !== '', fn ($q) => $q->where('created_at', '<=', $dateTo . ' 23:59:59'))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('action', 'like', $like)
                        ->orWhere('subject_type', 'like', $like)
                        ->orWhere('ip', 'like', $like)
                        ->orWhereHas('user', function ($uq) use ($like) {
                            $uq->where('email', 'like', $like)
                                ->orWhereHas('employee', function ($eq) use ($like) {
                                    $eq->where('name', 'like', $like)
                                        ->orWhere('nip', 'like', $like);
                                });
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate($perPage);

        $availableActions = Cache::remember('admin:activity_logs:actions', 600, fn () => ActivityLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->all());

        $payload = $logs->toArray();
        $payload['available_actions'] = $availableActions;

        return response()->json($payload);
    }
}
