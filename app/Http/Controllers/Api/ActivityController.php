<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Team;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class ActivityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $userTeamIds = $user->teams()->pluck('teams.id')->all();

        $query = Activity::query()
            ->with([
                'creator.employee:id,name,position',
                'targetTeam:id,code,name',
                'targetUser.employee:id,name,nip,position',
                'completedBy.employee:id,name',
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->string('status')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', (string) $request->string('priority')))
            ->when($request->filled('target_type'), fn ($q) => $q->where('target_type', (string) $request->string('target_type')))
            ->when($request->filled('team_id'), fn ($q) => $q->where('target_team_id', (int) $request->integer('team_id')))
            ->when($request->boolean('mine'), fn ($q) => $this->scopeAssignedToUser($q, $user, $userTeamIds))
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE priority WHEN 'mendesak' THEN 0 WHEN 'tinggi' THEN 1 ELSE 2 END")
            ->orderBy('due_date')
            ->orderByDesc('id');

        $items = $query->limit(100)->get()->map(
            fn (Activity $a) => $this->serialize($a, $user, $userTeamIds)
        );

        $myActiveCount = $this->scopeAssignedToUser(
            Activity::query()->whereIn('status', ['open', 'in_progress']),
            $user,
            $userTeamIds
        )->count();

        return response()->json([
            'data' => $items,
            'meta' => [
                'my_active_count' => $myActiveCount,
                'can_manage' => (bool) ($user->is_head || $user->is_super_admin),
            ],
        ]);
    }

    public function mySummary(Request $request): JsonResponse
    {
        $user = $request->user();
        $userTeamIds = $user->teams()->pluck('teams.id')->all();

        $activeQuery = $this->scopeAssignedToUser(
            Activity::query()
                ->with(['targetTeam:id,code,name', 'creator.employee:id,name'])
                ->whereIn('status', ['open', 'in_progress']),
            $user,
            $userTeamIds
        );

        $count = (clone $activeQuery)->count();
        $top = $activeQuery
            ->orderByRaw("CASE priority WHEN 'mendesak' THEN 0 WHEN 'tinggi' THEN 1 ELSE 2 END")
            ->orderBy('due_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Activity $a) => [
                'id' => $a->id,
                'title' => $a->title,
                'priority' => $a->priority,
                'status' => $a->status,
                'target_type' => $a->target_type,
                'target_team_name' => $a->targetTeam?->name,
                'due_date' => $a->due_date?->format('Y-m-d'),
                'creator_name' => $a->creator?->employee?->name ?? 'Kepala BPS',
            ]);

        return response()->json([
            'active_count' => $count,
            'items' => $top,
        ]);
    }

    public function fastestCompletions(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_head || $user->is_super_admin, 403);

        $limit = max(1, min((int) $request->integer('limit', 10), 30));

        $items = Activity::query()
            ->with([
                'completedBy.employee:id,name,nip,position',
                'targetTeam:id,code,name',
            ])
            ->where('status', 'done')
            ->whereNotNull('completed_at')
            ->orderByRaw('TIMESTAMPDIFF(SECOND, created_at, completed_at) ASC')
            ->orderByDesc('completed_at')
            ->limit($limit)
            ->get()
            ->map(function (Activity $a) {
                $seconds = max(0, (int) $a->created_at->diffInSeconds($a->completed_at, false));

                return [
                    'id' => $a->id,
                    'title' => $a->title,
                    'completed_by_name' => $a->completedBy?->employee?->name ?? $a->completedBy?->email ?? 'Pegawai',
                    'completed_by_nip' => $a->completedBy?->employee?->nip,
                    'target_team_name' => $a->targetTeam?->name,
                    'duration_seconds' => $seconds,
                    'created_at' => $a->created_at?->toISOString(),
                    'completed_at' => $a->completed_at?->toISOString(),
                ];
            })
            ->values();

        return response()->json(['data' => $items]);
    }

    public function assignees(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_head || $user->is_super_admin, 403);

        $teams = Team::query()->orderBy('id')->get(['id', 'code', 'name']);
        $users = User::query()
            ->where('is_active', true)
            ->where('is_super_admin', false)
            ->where('is_head', false)
            ->with('employee:id,name,nip,position')
            ->get(['id', 'employee_id', 'email'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->employee?->name ?? $u->email ?? "User #{$u->id}",
                'nip' => $u->employee?->nip ?? '',
                'position' => $u->employee?->position ?? '',
            ])
            ->sortBy('name')
            ->values();

        return response()->json([
            'teams' => $teams,
            'users' => $users,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_head || $user->is_super_admin, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'target_type' => ['required', Rule::in(['all', 'team', 'user'])],
            'target_team_id' => ['required_if:target_type,team', 'nullable', 'integer', 'exists:teams,id'],
            'target_user_id' => ['required_if:target_type,user', 'nullable', 'integer', 'exists:users,id'],
            'priority' => ['sometimes', Rule::in(['normal', 'tinggi', 'mendesak'])],
            'due_date' => ['nullable', 'date'],
        ]);

        if ($data['target_type'] !== 'team') {
            $data['target_team_id'] = null;
        }
        if ($data['target_type'] !== 'user') {
            $data['target_user_id'] = null;
        }

        $activity = Activity::create([
            'title' => trim($data['title']),
            'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
            'created_by' => $user->id,
            'target_type' => $data['target_type'],
            'target_team_id' => $data['target_team_id'] ?? null,
            'target_user_id' => $data['target_user_id'] ?? null,
            'priority' => $data['priority'] ?? 'normal',
            'status' => 'open',
            'due_date' => $data['due_date'] ?? null,
        ]);

        ActivityLogger::log('activity.create', $activity, [
            'target_type' => $activity->target_type,
            'target_team_id' => $activity->target_team_id,
            'target_user_id' => $activity->target_user_id,
        ]);

        $activity->load([
            'creator.employee:id,name,position',
            'targetTeam:id,code,name',
            'targetUser.employee:id,name,nip,position',
            'completedBy.employee:id,name',
        ]);

        return response()->json([
            'data' => $this->serialize($activity, $user, $user->teams()->pluck('teams.id')->all()),
        ], 201);
    }

    public function update(Request $request, Activity $activity): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_head || $user->is_super_admin, 403);

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'target_type' => ['sometimes', Rule::in(['all', 'team', 'user'])],
            'target_team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'target_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'priority' => ['sometimes', Rule::in(['normal', 'tinggi', 'mendesak'])],
            'status' => ['sometimes', Rule::in(['open', 'in_progress', 'done'])],
            'due_date' => ['nullable', 'date'],
            'progress_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $targetType = $data['target_type'] ?? $activity->target_type;
        if ($targetType === 'team' && empty($data['target_team_id'] ?? $activity->target_team_id)) {
            return response()->json(['message' => 'Pilih tim kerja tujuan penugasan.'], 422);
        }
        if ($targetType === 'user' && empty($data['target_user_id'] ?? $activity->target_user_id)) {
            return response()->json(['message' => 'Pilih pegawai tujuan penugasan.'], 422);
        }

        if ($targetType !== 'team') {
            $data['target_team_id'] = null;
        }
        if ($targetType !== 'user') {
            $data['target_user_id'] = null;
        }

        $wasDone = $activity->status === 'done';
        if (isset($data['status'])) {
            if ($data['status'] === 'done' && ! $wasDone) {
                $data['completed_at'] = now();
                $data['completed_by'] = $user->id;
            } elseif ($data['status'] !== 'done') {
                $data['completed_at'] = null;
                $data['completed_by'] = null;
            }
        }

        $activity->update($data);
        $activity->load([
            'creator.employee:id,name,position',
            'targetTeam:id,code,name',
            'targetUser.employee:id,name,nip,position',
            'completedBy.employee:id,name',
        ]);

        if (! $wasDone && $activity->status === 'done') {
            $user->loadMissing('employee:id,name,nip');
            ActivityLogger::log('activity.complete', $activity, [
                'tugas' => $activity->title,
                'diselesaikan_oleh' => $user->employee?->name ?? $user->email,
                'nip' => $user->employee?->nip,
                'tim_tujuan' => $activity->targetTeam?->name ?? ($activity->target_type === 'all' ? 'Seluruh Pegawai' : null),
                'catatan' => $activity->progress_note,
            ], $user->id);
            Cache::forget('admin:activity_logs:actions');
        } else {
            ActivityLogger::log('activity.update', $activity, [
                'tugas' => $activity->title,
            ], $user->id);
        }

        return response()->json([
            'data' => $this->serialize($activity, $user, $user->teams()->pluck('teams.id')->all()),
        ]);
    }

    public function updateStatus(Request $request, Activity $activity): JsonResponse
    {
        $user = $request->user();
        $userTeamIds = $user->teams()->pluck('teams.id')->all();

        $isAssigned = $this->isAssignedToUser($activity, $user, $userTeamIds);
        abort_unless($user->is_head || $user->is_super_admin || $isAssigned, 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'in_progress', 'done'])],
            'progress_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $updates = [
            'status' => $data['status'],
        ];
        if (array_key_exists('progress_note', $data)) {
            $note = $data['progress_note'];
            $updates['progress_note'] = ($note !== null && trim($note) !== '') ? trim($note) : null;
        }
        if ($data['status'] === 'done') {
            $updates['completed_at'] = now();
            $updates['completed_by'] = $user->id;
        } else {
            $updates['completed_at'] = null;
            $updates['completed_by'] = null;
        }

        $activity->update($updates);
        $activity->load([
            'creator.employee:id,name,position',
            'targetTeam:id,code,name',
            'targetUser.employee:id,name,nip,position',
            'completedBy.employee:id,name',
        ]);
        $user->loadMissing('employee:id,name,nip');

        if ($data['status'] === 'done') {
            ActivityLogger::log('activity.complete', $activity, [
                'tugas' => $activity->title,
                'diselesaikan_oleh' => $user->employee?->name ?? $user->email,
                'nip' => $user->employee?->nip,
                'tim_tujuan' => $activity->targetTeam?->name ?? ($activity->target_type === 'all' ? 'Seluruh Pegawai' : null),
                'catatan' => $activity->progress_note,
            ], $user->id);
        } else {
            ActivityLogger::log('activity.status', $activity, [
                'tugas' => $activity->title,
                'status' => $data['status'],
                'diperbarui_oleh' => $user->employee?->name ?? $user->email,
                'catatan' => $activity->progress_note,
            ], $user->id);
        }
        Cache::forget('admin:activity_logs:actions');

        return response()->json([
            'data' => $this->serialize($activity, $user, $userTeamIds),
        ]);
    }

    public function destroy(Request $request, Activity $activity): Response
    {
        $user = $request->user();
        abort_unless($user->is_head || $user->is_super_admin, 403);

        ActivityLogger::log('activity.delete', $activity, ['title' => $activity->title]);
        $activity->delete();

        return response()->noContent();
    }

    private function scopeAssignedToUser(Builder $query, User $user, array $userTeamIds): Builder
    {
        $isExecutive = (bool) ($user->is_super_admin || $user->is_head);

        return $query->where(function (Builder $sub) use ($user, $userTeamIds, $isExecutive) {
            if (! $isExecutive) {
                $sub->where('target_type', 'all')
                    ->orWhere(function (Builder $q) use ($user) {
                        $q->where('target_type', 'user')->where('target_user_id', $user->id);
                    });

                if (count($userTeamIds) > 0) {
                    $sub->orWhere(function (Builder $q) use ($userTeamIds) {
                        $q->where('target_type', 'team')->whereIn('target_team_id', $userTeamIds);
                    });
                }
            } else {
                // Super Admin & Kepala BPS tidak ikut terkena penugasan "Semua Tim/Pegawai"
                $sub->where('target_type', 'user')->where('target_user_id', $user->id);
            }
        });
    }

    private function isAssignedToUser(Activity $activity, User $user, array $userTeamIds): bool
    {
        $isExecutive = (bool) ($user->is_super_admin || $user->is_head);

        if ($activity->target_type === 'all') {
            return ! $isExecutive;
        }
        if ($activity->target_type === 'user') {
            return (int) $activity->target_user_id === (int) $user->id;
        }
        if ($activity->target_type === 'team') {
            return ! $isExecutive
                && in_array((int) $activity->target_team_id, array_map('intval', $userTeamIds), true);
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Activity $a, User $user, array $userTeamIds): array
    {
        return [
            'id' => $a->id,
            'title' => $a->title,
            'description' => $a->description,
            'target_type' => $a->target_type,
            'target_team_id' => $a->target_team_id,
            'target_team' => $a->targetTeam ? [
                'id' => $a->targetTeam->id,
                'code' => $a->targetTeam->code,
                'name' => $a->targetTeam->name,
            ] : null,
            'target_user_id' => $a->target_user_id,
            'target_user' => $a->targetUser ? [
                'id' => $a->targetUser->id,
                'name' => $a->targetUser->employee?->name ?? $a->targetUser->email,
                'nip' => $a->targetUser->employee?->nip,
                'position' => $a->targetUser->employee?->position,
            ] : null,
            'priority' => $a->priority,
            'status' => $a->status,
            'due_date' => $a->due_date?->format('Y-m-d'),
            'progress_note' => $a->progress_note,
            'completed_at' => $a->completed_at?->toISOString(),
            'completed_by_name' => $a->completedBy?->employee?->name,
            'creator_name' => $a->creator?->employee?->name ?? 'Kepala BPS',
            'creator_position' => $a->creator?->employee?->position,
            'is_assigned_to_me' => $this->isAssignedToUser($a, $user, $userTeamIds),
            'created_at' => $a->created_at?->toISOString(),
            'updated_at' => $a->updated_at?->toISOString(),
        ];
    }
}
