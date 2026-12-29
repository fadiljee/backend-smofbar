<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ActivityLogController extends Controller
{
    private const TASK_ACTIONS = [
        'activity.complete',
        'activity.status',
        'activity.create',
        'activity.update',
        'activity.delete',
        'activity.revise',
        'activity.close',
        'activity.reopen',
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_super_admin || $user->is_head, 403);

        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $isHeadOnly = $user->is_head && ! $user->is_super_admin;
        $scope = $isHeadOnly ? 'tasks' : trim((string) $request->query('scope', 'all'));

        $perPage = max(1, min((int) $request->integer('per_page', 20), 100));
        $search = trim((string) $request->query('q', ''));
        $action = trim((string) $request->query('action', ''));
        $team = trim((string) $request->query('team', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $logs = ActivityLog::query()
            ->with('user.employee:id,nip,name')
            ->when($scope === 'tasks', fn ($q) => $q->whereIn('action', self::TASK_ACTIONS))
            ->when($action !== '', fn ($q) => $q->where('action', $action))
            ->when($team !== '', fn ($q) => $q->where('properties', 'like', '%'.$team.'%'))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', (int) $request->integer('user_id')))
            ->when($dateFrom !== '', fn ($q) => $q->where('created_at', '>=', Carbon::parse($dateFrom)->startOfDay()))
            ->when($dateTo !== '', fn ($q) => $q->where('created_at', '<=', Carbon::parse($dateTo)->endOfDay()))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('action', 'like', $like)
                        ->orWhere('subject_type', 'like', $like)
                        ->orWhere('properties', 'like', $like)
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

        $availableActions = $scope === 'tasks'
            ? self::TASK_ACTIONS
            : Cache::remember('admin:activity_logs:actions', 600, fn () => ActivityLog::query()
                ->select('action')
                ->distinct()
                ->orderBy('action')
                ->pluck('action')
                ->all());

        $payload = $logs->toArray();
        $payload['available_actions'] = $availableActions;
        $payload['scope'] = $scope;

        return response()->json($payload);
    }
}
