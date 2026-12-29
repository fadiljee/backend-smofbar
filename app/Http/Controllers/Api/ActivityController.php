<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ActivityRecipient;
use App\Models\Team;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ActivityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $userTeamIds = $user->teams()->pluck('teams.id')->all();
        $isExecutive = (bool) ($user->is_super_admin || $user->is_head);

        $isHeadOnly = (bool) ($user->is_head && ! $user->is_super_admin);

        $query = Activity::query()
            ->with([
                'creator.employee:id,name,position',
                'targetTeam:id,code,name',
                'targetUser.employee:id,name,nip,position',
                'completedBy.employee:id,name',
                'recipients' => function ($q) use ($user, $userTeamIds, $isExecutive) {
                    $q->with(['team:id,code,name', 'user.employee:id,name,nip', 'completedBy.employee:id,name']);
                    $q->where(function (Builder $sub) use ($user, $userTeamIds, $isExecutive) {
                        $sub->where(function (Builder $u) use ($user) {
                            $u->where('recipient_type', 'user')->where('user_id', $user->id);
                        });
                        if (! $isExecutive && count($userTeamIds) > 0) {
                            $sub->orWhere(function (Builder $t) use ($userTeamIds) {
                                $t->where('recipient_type', 'team')->whereIn('team_id', $userTeamIds);
                            });
                        }
                    });
                    $q->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")
                        ->orderBy('id');
                },
            ])
            ->withCount([
                'recipients as recipients_total',
                'recipients as recipients_done' => fn (Builder $q) => $q->where('status', 'done'),
                'recipients as recipients_in_progress' => fn (Builder $q) => $q->where('status', 'in_progress'),
                'recipients as recipients_open' => fn (Builder $q) => $q->where('status', 'open'),
            ])
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->string('status')))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', (string) $request->string('priority')))
            ->when($request->filled('target_type'), fn ($q) => $q->where('target_type', (string) $request->string('target_type')))
            ->when($request->filled('team_id'), function (Builder $q) use ($request) {
                $teamId = (int) $request->integer('team_id');
                $q->where(function (Builder $sub) use ($teamId) {
                    $sub->where('target_team_id', $teamId)
                        ->orWhereHas('recipients', fn (Builder $r) => $r->where('recipient_type', 'team')->where('team_id', $teamId));
                });
            })
            ->when(! $isHeadOnly || $request->boolean('mine'), fn ($q) => $this->scopeAssignedToUser($q, $user, $userTeamIds))
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE priority WHEN 'mendesak' THEN 0 WHEN 'tinggi' THEN 1 ELSE 2 END")
            ->orderBy('due_date')
            ->orderByDesc('id');

        $activityModels = $query->limit(100)->get();
        $targetMap = [];
        if ($isHeadOnly && $activityModels->isNotEmpty()) {
            $allRecipients = ActivityRecipient::query()
                ->whereIn('activity_id', $activityModels->pluck('id')->all())
                ->get(['activity_id', 'recipient_type', 'team_id', 'user_id']);
            foreach ($allRecipients as $rec) {
                $aid = (int) $rec->activity_id;
                $targetMap[$aid] ??= ['team_ids' => [], 'user_ids' => []];
                if ($rec->recipient_type === 'team' && $rec->team_id !== null) {
                    $targetMap[$aid]['team_ids'][] = (int) $rec->team_id;
                } elseif ($rec->recipient_type === 'user' && $rec->user_id !== null) {
                    $targetMap[$aid]['user_ids'][] = (int) $rec->user_id;
                }
            }
        }

        $items = $activityModels->map(
            fn (Activity $a) => $this->serialize(
                $a,
                $user,
                $userTeamIds,
                $isHeadOnly ? ($targetMap[(int) $a->id] ?? ['team_ids' => [], 'user_ids' => []]) : null
            )
        );

        $myActiveCount = $this->scopeMyActiveTasks(Activity::query(), $user, $userTeamIds)->count();

        return response()->json([
            'data' => $items,
            'meta' => [
                'my_active_count' => $myActiveCount,
                'can_manage' => (bool) ($user->is_head && ! $user->is_super_admin),
            ],
        ]);
    }

    public function mySummary(Request $request): JsonResponse
    {
        $user = $request->user();
        $userTeamIds = $user->teams()->pluck('teams.id')->all();

        $activeQuery = $this->scopeMyActiveTasks(
            Activity::query()->with(['targetTeam:id,code,name', 'creator.employee:id,name']),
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
        abort_unless($user->is_head && ! $user->is_super_admin, 403, 'Hanya Kepala BPS yang dapat mengelola penugasan.');

        $limit = max(1, min((int) $request->integer('limit', 30), 100));
        $activityId = $request->filled('activity_id') ? (int) $request->integer('activity_id') : null;
        $teamId = $request->filled('team_id') ? (int) $request->integer('team_id') : null;
        $from = $request->filled('from') ? (string) $request->string('from') : null;
        $to = $request->filled('to') ? (string) $request->string('to') : null;
        $search = trim((string) $request->string('search', ''));

        $query = ActivityRecipient::query()
            ->with([
                'activity:id,title,created_at,target_type',
                'completedBy.employee:id,name,nip,position',
                'user.employee:id,name,nip,position',
                'team:id,code,name',
            ])
            ->where('status', 'done')
            ->whereNotNull('completed_at')
            ->whereHas('activity')
            ->when($activityId, fn (Builder $q) => $q->where('activity_id', $activityId))
            ->when($teamId, function (Builder $q) use ($teamId) {
                $q->where(function (Builder $sub) use ($teamId) {
                    $sub->where('team_id', $teamId)
                        ->orWhereHas('user.teams', fn (Builder $t) => $t->where('teams.id', $teamId))
                        ->orWhereHas('completedBy.teams', fn (Builder $t) => $t->where('teams.id', $teamId));
                });
            })
            ->when($from, fn (Builder $q) => $q->whereDate('completed_at', '>=', $from))
            ->when($to, fn (Builder $q) => $q->whereDate('completed_at', '<=', $to))
            ->when($search !== '', function (Builder $q) use ($search) {
                $like = '%' . $search . '%';
                $q->where(function (Builder $sub) use ($like) {
                    $sub->whereHas('activity', fn (Builder $a) => $a->where('title', 'like', $like))
                        ->orWhereHas('completedBy.employee', fn (Builder $e) => $e->where('name', 'like', $like)->orWhere('nip', 'like', $like))
                        ->orWhereHas('user.employee', fn (Builder $e) => $e->where('name', 'like', $like)->orWhere('nip', 'like', $like))
                        ->orWhereHas('team', fn (Builder $t) => $t->where('name', 'like', $like));
                });
            });

        $driver = $query->getConnection()->getDriverName();
        $durationOrderSql = match ($driver) {
            'sqlite' => "(strftime('%s', completed_at) - strftime('%s', created_at)) ASC",
            'pgsql' => 'EXTRACT(EPOCH FROM (completed_at - created_at)) ASC',
            default => 'TIMESTAMPDIFF(SECOND, created_at, completed_at) ASC',
        };

        $items = $query
            ->orderByRaw($durationOrderSql)
            ->orderByDesc('completed_at')
            ->limit($limit)
            ->get()
            ->map(function (ActivityRecipient $r) {
                $startAt = $r->activity?->created_at ?? $r->created_at;
                $seconds = max(0, (int) $startAt->diffInSeconds($r->completed_at, false));
                $completer = $r->completedBy ?? $r->user;

                return [
                    'id' => $r->id,
                    'activity_id' => $r->activity_id,
                    'title' => $r->activity?->title ?? 'Penugasan',
                    'recipient_type' => $r->recipient_type,
                    'completed_by_name' => $completer?->employee?->name ?? $completer?->email ?? 'Pegawai',
                    'completed_by_nip' => $completer?->employee?->nip,
                    'completed_by_avatar_url' => $completer?->avatar_path
                        ? url('/storage/' . ltrim($completer->avatar_path, '/'))
                        : null,
                    'target_team_name' => $r->team?->name,
                    'progress_note' => $r->progress_note,
                    'evidence_url' => $r->evidence_url,
                    'evidence_image_url' => $this->evidenceImageUrl($r->evidence_image_path),
                    'duration_seconds' => $seconds,
                    'created_at' => $startAt?->toISOString(),
                    'completed_at' => $r->completed_at?->toISOString(),
                ];
            })
            ->values();

        $activityOptions = Activity::query()
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'title']);

        $teamOptions = Team::query()
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        return response()->json([
            'data' => $items,
            'filters' => [
                'activities' => $activityOptions,
                'teams' => $teamOptions,
            ],
        ]);
    }

    public function recipients(Request $request, Activity $activity): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_head && ! $user->is_super_admin, 403, 'Hanya Kepala BPS yang dapat mengelola penugasan.');

        $rows = $activity->recipients()
            ->with([
                'user.employee:id,name,nip,position',
                'team:id,code,name',
                'completedBy.employee:id,name,nip',
            ])
            ->orderByRaw("CASE status WHEN 'done' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")
            ->orderBy('completed_at')
            ->orderBy('id')
            ->get()
            ->map(fn (ActivityRecipient $r) => $this->serializeRecipient($r, $activity));

        return response()->json([
            'data' => $rows,
            'meta' => [
                'total' => $rows->count(),
                'done' => $rows->where('status', 'done')->count(),
                'in_progress' => $rows->where('status', 'in_progress')->count(),
                'open' => $rows->where('status', 'open')->count(),
            ],
        ]);
    }

    public function assignees(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_head && ! $user->is_super_admin, 403, 'Hanya Kepala BPS yang dapat mengelola penugasan.');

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
        abort_unless($user->is_head && ! $user->is_super_admin, 403, 'Hanya Kepala BPS yang dapat mengelola penugasan.');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'target_type' => ['required', Rule::in(['all', 'all_teams', 'team', 'user'])],
            'target_team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'target_team_ids' => ['nullable', 'array'],
            'target_team_ids.*' => ['integer', 'exists:teams,id'],
            'target_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'target_user_ids' => ['nullable', 'array'],
            'target_user_ids.*' => ['integer', 'exists:users,id'],
            'priority' => ['sometimes', Rule::in(['normal', 'tinggi', 'mendesak'])],
            'due_date' => ['nullable', 'date'],
        ]);

        [$teamIds, $userIds] = $this->resolveTargets($data);

        if ($data['target_type'] === 'team' && count($teamIds) === 0) {
            return response()->json(['message' => 'Pilih minimal satu tim kerja tujuan penugasan.'], 422);
        }
        if ($data['target_type'] === 'user' && count($userIds) === 0) {
            return response()->json(['message' => 'Pilih minimal satu pegawai tujuan penugasan.'], 422);
        }

        $activity = DB::transaction(function () use ($user, $data, $teamIds, $userIds) {
            $activity = Activity::create([
                'title' => trim($data['title']),
                'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
                'created_by' => $user->id,
                'target_type' => $data['target_type'],
                'target_team_id' => ($data['target_type'] === 'team' && count($teamIds) === 1) ? $teamIds[0] : null,
                'target_user_id' => ($data['target_type'] === 'user' && count($userIds) === 1) ? $userIds[0] : null,
                'priority' => $data['priority'] ?? 'normal',
                'status' => 'open',
                'due_date' => $data['due_date'] ?? null,
                'closed_manually' => false,
            ]);

            $this->createRecipients($activity, $teamIds, $userIds);

            return $activity;
        });

        ActivityLogger::log('activity.create', $activity, [
            'tugas' => $activity->title,
            'target_type' => $activity->target_type,
            'recipients_count' => $activity->recipients()->count(),
        ]);

        return response()->json([
            'data' => $this->loadAndSerialize($activity, $user),
        ], 201);
    }

    public function update(Request $request, Activity $activity): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_head && ! $user->is_super_admin, 403, 'Hanya Kepala BPS yang dapat mengelola penugasan.');

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'target_type' => ['sometimes', Rule::in(['all', 'all_teams', 'team', 'user'])],
            'target_team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'target_team_ids' => ['nullable', 'array'],
            'target_team_ids.*' => ['integer', 'exists:teams,id'],
            'target_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'target_user_ids' => ['nullable', 'array'],
            'target_user_ids.*' => ['integer', 'exists:users,id'],
            'priority' => ['sometimes', Rule::in(['normal', 'tinggi', 'mendesak'])],
            'due_date' => ['nullable', 'date'],
        ]);

        $hasProgress = $activity->recipients()->whereIn('status', ['in_progress', 'done'])->exists();
        $targetChanged = isset($data['target_type']) && $data['target_type'] !== $activity->target_type;

        if ($hasProgress && $targetChanged) {
            return response()->json([
                'message' => 'Tipe tujuan penugasan tidak dapat diubah karena sudah ada penerima yang memulai/menyelesaikan tugas.',
            ], 422);
        }

        DB::transaction(function () use ($activity, $data, $hasProgress) {
            $updates = [
                'title' => isset($data['title']) ? trim($data['title']) : $activity->title,
                'description' => array_key_exists('description', $data)
                    ? ($data['description'] !== null && trim($data['description']) !== '' ? trim($data['description']) : null)
                    : $activity->description,
                'priority' => $data['priority'] ?? $activity->priority,
                'due_date' => array_key_exists('due_date', $data) ? $data['due_date'] : $activity->due_date,
            ];

            if (! $hasProgress && isset($data['target_type'])) {
                [$teamIds, $userIds] = $this->resolveTargets($data);
                if (
                    ($data['target_type'] === 'team' && count($teamIds) > 0) ||
                    ($data['target_type'] === 'user' && count($userIds) > 0) ||
                    in_array($data['target_type'], ['all', 'all_teams'], true)
                ) {
                    $updates['target_type'] = $data['target_type'];
                    $updates['target_team_id'] = ($data['target_type'] === 'team' && count($teamIds) === 1) ? $teamIds[0] : null;
                    $updates['target_user_id'] = ($data['target_type'] === 'user' && count($userIds) === 1) ? $userIds[0] : null;
                    $activity->update($updates);
                    $activity->recipients()->delete();
                    $this->createRecipients($activity, $teamIds, $userIds);

                    return;
                }
            }

            $activity->update($updates);
        });

        ActivityLogger::log('activity.update', $activity, [
            'tugas' => $activity->title,
        ], $user->id);

        return response()->json([
            'data' => $this->loadAndSerialize($activity, $user),
        ]);
    }

    public function updateStatus(Request $request, Activity $activity): JsonResponse
    {
        $user = $request->user();
        $userTeamIds = $user->teams()->pluck('teams.id')->all();
        $isHeadOnly = (bool) ($user->is_head && ! $user->is_super_admin);

        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'in_progress', 'done'])],
            'progress_note' => ['nullable', 'string', 'max:2000'],
            'evidence_url' => ['nullable', 'url:http,https', 'max:500'],
            'evidence_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_evidence_image' => ['nullable', 'boolean'],
            'recipient_id' => ['nullable', 'integer'],
        ]);

        $recipient = $this->findTargetRecipient($activity, $user, $userTeamIds, $isHeadOnly, isset($data['recipient_id']) ? (int) $data['recipient_id'] : null);

        if (! $recipient) {
            abort_unless($isHeadOnly, 403, 'Anda tidak termasuk penerima penugasan ini.');
        }

        if ($activity->closed_manually && ! $isHeadOnly) {
            return response()->json([
                'message' => 'Penugasan ini sudah ditutup oleh Kepala BPS dan tidak dapat diubah lagi.',
            ], 422);
        }

        if ($recipient && $recipient->status === 'done' && ! $isHeadOnly) {
            return response()->json([
                'message' => 'Penugasan yang sudah ditandai selesai tidak dapat diubah lagi. Hubungi Kepala BPS jika diperlukan revisi.',
            ], 422);
        }

        $uploadedPath = null;
        if ($request->hasFile('evidence_image')) {
            $uploadedPath = $this->storeOptimizedEvidenceImage($request->file('evidence_image'));
        }

        if (! $recipient) {

            $oldPath = $activity->evidence_image_path;
            $nextImagePath = $oldPath;
            if ($uploadedPath !== null) {
                $nextImagePath = $uploadedPath;
            } elseif ($request->boolean('remove_evidence_image')) {
                $nextImagePath = null;
            }

            $activity->update([
                'status' => $data['status'],
                'progress_note' => array_key_exists('progress_note', $data) ? $this->cleanText($data['progress_note']) : $activity->progress_note,
                'evidence_url' => array_key_exists('evidence_url', $data) ? $this->cleanText($data['evidence_url']) : $activity->evidence_url,
                'evidence_image_path' => $nextImagePath,
                'completed_at' => $data['status'] === 'done' ? now() : null,
                'completed_by' => $data['status'] === 'done' ? $user->id : null,
            ]);

            if ($oldPath && $oldPath !== $nextImagePath) {
                $this->deleteEvidenceImage($oldPath);
            }

            return response()->json(['data' => $this->loadAndSerialize($activity, $user)]);
        }

        $oldPath = $recipient->evidence_image_path;
        $nextEvidenceUrl = array_key_exists('evidence_url', $data)
            ? $this->cleanText($data['evidence_url'])
            : $recipient->evidence_url;

        $nextImagePath = $oldPath;
        if ($uploadedPath !== null) {
            $nextImagePath = $uploadedPath;
        } elseif ($request->boolean('remove_evidence_image')) {
            $nextImagePath = null;
        }

        if ($data['status'] === 'done' && ! $nextEvidenceUrl && ! $nextImagePath) {
            if ($uploadedPath !== null) {
                $this->deleteEvidenceImage($uploadedPath);
            }

            return response()->json([
                'message' => 'Wajib melampirkan minimal tautan bukti atau foto bukti sebelum menandai tugas selesai.',
            ], 422);
        }

        $updates = [
            'status' => $data['status'],
        ];
        if (array_key_exists('progress_note', $data)) {
            $updates['progress_note'] = $this->cleanText($data['progress_note']);
        }
        if (array_key_exists('evidence_url', $data)) {
            $updates['evidence_url'] = $nextEvidenceUrl;
        }
        if ($uploadedPath !== null) {
            $updates['evidence_image_path'] = $uploadedPath;
        } elseif ($request->boolean('remove_evidence_image')) {
            $updates['evidence_image_path'] = null;
        }
        if ($data['status'] === 'done') {
            $updates['completed_at'] = now();
            $updates['completed_by'] = $user->id;
            $updates['revision_note'] = null;
        } else {
            $updates['completed_at'] = null;
            $updates['completed_by'] = null;
        }

        $recipient->update($updates);

        if ($oldPath && array_key_exists('evidence_image_path', $updates) && $oldPath !== $updates['evidence_image_path']) {
            $this->deleteEvidenceImage($oldPath);
        }
        $this->syncParentStatus($activity, $user);

        $user->loadMissing('employee:id,name,nip');
        $recipient->loadMissing('team:id,name');

        if ($data['status'] === 'done') {
            ActivityLogger::log('activity.complete', $activity, [
                'tugas' => $activity->title,
                'diselesaikan_oleh' => $user->employee?->name ?? $user->email,
                'nip' => $user->employee?->nip,
                'tim_tujuan' => $recipient->team?->name ?? ($activity->target_type === 'all' ? 'Seluruh Pegawai' : null),
                'catatan' => $recipient->progress_note,
                'tautan_bukti' => $recipient->evidence_url,
            ], $user->id);
        } else {
            ActivityLogger::log('activity.status', $activity, [
                'tugas' => $activity->title,
                'status' => $data['status'],
                'diperbarui_oleh' => $user->employee?->name ?? $user->email,
                'catatan' => $recipient->progress_note,
            ], $user->id);
        }
        Cache::forget('admin:activity_logs:actions');

        return response()->json([
            'data' => $this->loadAndSerialize($activity, $user),
        ]);
    }

    public function reviseRecipient(Request $request, Activity $activity, ActivityRecipient $recipient): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_head && ! $user->is_super_admin, 403, 'Hanya Kepala BPS yang dapat mengelola penugasan.');
        abort_unless((int) $recipient->activity_id === (int) $activity->id, 404);

        $data = $request->validate([
            'revision_note' => ['required', 'string', 'max:1000'],
        ]);

        $recipient->update([
            'status' => 'in_progress',
            'completed_at' => null,
            'completed_by' => null,
            'revision_note' => trim($data['revision_note']),
        ]);

        $activity->closed_manually = false;
        $activity->save();
        $this->syncParentStatus($activity, $user);

        $recipient->loadMissing(['user.employee:id,name', 'team:id,name']);
        ActivityLogger::log('activity.revise', $activity, [
            'tugas' => $activity->title,
            'penerima' => $recipient->recipient_type === 'team'
                ? ('Tim ' . ($recipient->team?->name ?? '-'))
                : ($recipient->user?->employee?->name ?? $recipient->user?->email ?? '-'),
            'catatan_revisi' => $recipient->revision_note,
        ], $user->id);
        Cache::forget('admin:activity_logs:actions');

        return response()->json([
            'data' => $this->serializeRecipient($recipient->fresh(['user.employee:id,name,nip,position', 'team:id,code,name', 'completedBy.employee:id,name,nip']), $activity),
            'activity' => $this->loadAndSerialize($activity, $user),
        ]);
    }

    public function toggleClose(Request $request, Activity $activity): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_head && ! $user->is_super_admin, 403, 'Hanya Kepala BPS yang dapat mengelola penugasan.');

        $closed = $request->boolean('closed', true);

        if ($closed) {
            $activity->update([
                'closed_manually' => true,
                'status' => 'done',
                'completed_at' => now(),
                'completed_by' => $user->id,
            ]);
            ActivityLogger::log('activity.close', $activity, ['tugas' => $activity->title], $user->id);
        } else {
            $activity->closed_manually = false;
            $activity->save();
            $this->syncParentStatus($activity, $user);
            ActivityLogger::log('activity.reopen', $activity, ['tugas' => $activity->title], $user->id);
        }

        return response()->json([
            'data' => $this->loadAndSerialize($activity, $user),
        ]);
    }

    public function destroy(Request $request, Activity $activity): Response
    {
        $user = $request->user();
        abort_unless($user->is_head && ! $user->is_super_admin, 403, 'Hanya Kepala BPS yang dapat mengelola penugasan.');

        $pathsToDelete = $activity->recipients()
            ->whereNotNull('evidence_image_path')
            ->pluck('evidence_image_path')
            ->all();
        if ($activity->evidence_image_path) {
            $pathsToDelete[] = $activity->evidence_image_path;
        }

        ActivityLogger::log('activity.delete', $activity, ['title' => $activity->title]);
        $activity->delete();

        foreach ($pathsToDelete as $p) {
            $this->deleteEvidenceImage($p);
        }

        return response()->noContent();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private function resolveTargets(array $data): array
    {
        $teamIds = [];
        if (! empty($data['target_team_ids']) && is_array($data['target_team_ids'])) {
            $teamIds = array_values(array_unique(array_map('intval', $data['target_team_ids'])));
        } elseif (! empty($data['target_team_id'])) {
            $teamIds = [(int) $data['target_team_id']];
        }

        $userIds = [];
        if (! empty($data['target_user_ids']) && is_array($data['target_user_ids'])) {
            $userIds = array_values(array_unique(array_map('intval', $data['target_user_ids'])));
        } elseif (! empty($data['target_user_id'])) {
            $userIds = [(int) $data['target_user_id']];
        }

        return [$teamIds, $userIds];
    }

    /**
     * @param  array<int, int>  $teamIds
     * @param  array<int, int>  $userIds
     */
    private function createRecipients(Activity $activity, array $teamIds, array $userIds): void
    {
        $now = now();
        $rows = [];

        if ($activity->target_type === 'all') {
            $activeUserIds = User::query()
                ->where('is_active', true)
                ->where('is_super_admin', false)
                ->where('is_head', false)
                ->pluck('id')
                ->all();

            foreach ($activeUserIds as $uid) {
                $rows[] = [
                    'activity_id' => $activity->id,
                    'recipient_type' => 'user',
                    'user_id' => $uid,
                    'team_id' => null,
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        } elseif ($activity->target_type === 'all_teams') {
            $allTeamIds = Team::query()->orderBy('id')->pluck('id')->all();
            foreach ($allTeamIds as $tid) {
                $rows[] = [
                    'activity_id' => $activity->id,
                    'recipient_type' => 'team',
                    'user_id' => null,
                    'team_id' => $tid,
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        } elseif ($activity->target_type === 'team') {
            foreach ($teamIds as $tid) {
                $rows[] = [
                    'activity_id' => $activity->id,
                    'recipient_type' => 'team',
                    'user_id' => null,
                    'team_id' => $tid,
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        } elseif ($activity->target_type === 'user') {
            foreach ($userIds as $uid) {
                $rows[] = [
                    'activity_id' => $activity->id,
                    'recipient_type' => 'user',
                    'user_id' => $uid,
                    'team_id' => null,
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            ActivityRecipient::insert($chunk);
        }
    }

    /**
     * @param  array<int, int>  $userTeamIds
     */
    private function findTargetRecipient(
        Activity $activity,
        User $user,
        array $userTeamIds,
        bool $isExecutive,
        ?int $recipientId
    ): ?ActivityRecipient {
        if ($recipientId !== null) {
            $row = $activity->recipients()->where('id', $recipientId)->first();
            if (! $row) {
                return null;
            }
            if ($isExecutive || $this->recipientBelongsToUser($row, $user, $userTeamIds, $isExecutive)) {
                return $row;
            }
            abort(403, 'Anda tidak memiliki akses ke penerima penugasan ini.');
        }

        // Prefer direct user recipient
        $direct = $activity->recipients()
            ->where('recipient_type', 'user')
            ->where('user_id', $user->id)
            ->first();
        if ($direct) {
            return $direct;
        }

        if (! $isExecutive && count($userTeamIds) > 0) {
            return $activity->recipients()
                ->where('recipient_type', 'team')
                ->whereIn('team_id', $userTeamIds)
                ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")
                ->first();
        }

        return null;
    }

    /**
     * @param  array<int, int>  $userTeamIds
     */
    private function recipientBelongsToUser(
        ActivityRecipient $row,
        User $user,
        array $userTeamIds,
        bool $isExecutive
    ): bool {
        if ($row->recipient_type === 'user') {
            return (int) $row->user_id === (int) $user->id;
        }
        if ($row->recipient_type === 'team') {
            return ! $isExecutive
                && in_array((int) $row->team_id, array_map('intval', $userTeamIds), true);
        }

        return false;
    }

    private function syncParentStatus(Activity $activity, User $actor): void
    {
        if ($activity->closed_manually) {
            return;
        }

        $total = $activity->recipients()->count();
        if ($total === 0) {
            return;
        }

        $done = $activity->recipients()->where('status', 'done')->count();
        $inProgress = $activity->recipients()->where('status', 'in_progress')->count();

        if ($done >= $total) {
            $activity->update([
                'status' => 'done',
                'completed_at' => now(),
                'completed_by' => $actor->id,
            ]);
        } elseif ($done > 0 || $inProgress > 0) {
            $activity->update([
                'status' => 'in_progress',
                'completed_at' => null,
                'completed_by' => null,
            ]);
        } else {
            $activity->update([
                'status' => 'open',
                'completed_at' => null,
                'completed_by' => null,
            ]);
        }
    }

    /**
     * @param  array<int, int>  $userTeamIds
     */
    private function scopeAssignedToUser(Builder $query, User $user, array $userTeamIds): Builder
    {
        $isExecutive = (bool) ($user->is_super_admin || $user->is_head);

        return $query->whereHas('recipients', function (Builder $r) use ($user, $userTeamIds, $isExecutive) {
            $r->where(function (Builder $sub) use ($user, $userTeamIds, $isExecutive) {
                $sub->where(function (Builder $u) use ($user) {
                    $u->where('recipient_type', 'user')->where('user_id', $user->id);
                });
                if (! $isExecutive && count($userTeamIds) > 0) {
                    $sub->orWhere(function (Builder $t) use ($userTeamIds) {
                        $t->where('recipient_type', 'team')->whereIn('team_id', $userTeamIds);
                    });
                }
            });
        });
    }

    /**
     * Active tasks for the user's badge count (excludes tasks already completed by THIS user/team or closed manually).
     *
     * @param  array<int, int>  $userTeamIds
     */
    private function scopeMyActiveTasks(Builder $query, User $user, array $userTeamIds): Builder
    {
        $isExecutive = (bool) ($user->is_super_admin || $user->is_head);

        return $query
            ->where('closed_manually', false)
            ->whereHas('recipients', function (Builder $r) use ($user, $userTeamIds, $isExecutive) {
                $r->whereIn('status', ['open', 'in_progress'])
                    ->where(function (Builder $sub) use ($user, $userTeamIds, $isExecutive) {
                        $sub->where(function (Builder $u) use ($user) {
                            $u->where('recipient_type', 'user')->where('user_id', $user->id);
                        });
                        if (! $isExecutive && count($userTeamIds) > 0) {
                            $sub->orWhere(function (Builder $t) use ($userTeamIds) {
                                $t->where('recipient_type', 'team')->whereIn('team_id', $userTeamIds);
                            });
                        }
                    });
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function loadAndSerialize(Activity $activity, User $user): array
    {
        $userTeamIds = $user->teams()->pluck('teams.id')->all();
        $isExecutive = (bool) ($user->is_super_admin || $user->is_head);
        $isHeadOnly = (bool) ($user->is_head && ! $user->is_super_admin);

        $activity->load([
            'creator.employee:id,name,position',
            'targetTeam:id,code,name',
            'targetUser.employee:id,name,nip,position',
            'completedBy.employee:id,name',
            'recipients' => function ($q) use ($user, $userTeamIds, $isExecutive) {
                $q->with(['team:id,code,name', 'user.employee:id,name,nip', 'completedBy.employee:id,name']);
                $q->where(function (Builder $sub) use ($user, $userTeamIds, $isExecutive) {
                    $sub->where(function (Builder $u) use ($user) {
                        $u->where('recipient_type', 'user')->where('user_id', $user->id);
                    });
                    if (! $isExecutive && count($userTeamIds) > 0) {
                        $sub->orWhere(function (Builder $t) use ($userTeamIds) {
                            $t->where('recipient_type', 'team')->whereIn('team_id', $userTeamIds);
                        });
                    }
                });
                $q->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 ELSE 2 END")
                    ->orderBy('id');
            },
        ])->loadCount([
            'recipients as recipients_total',
            'recipients as recipients_done' => fn (Builder $q) => $q->where('status', 'done'),
            'recipients as recipients_in_progress' => fn (Builder $q) => $q->where('status', 'in_progress'),
            'recipients as recipients_open' => fn (Builder $q) => $q->where('status', 'open'),
        ]);

        $targetIds = null;
        if ($isHeadOnly) {
            $allRecipients = ActivityRecipient::query()
                ->where('activity_id', $activity->id)
                ->get(['recipient_type', 'team_id', 'user_id']);
            $targetIds = [
                'team_ids' => $allRecipients
                    ->where('recipient_type', 'team')
                    ->pluck('team_id')
                    ->filter(fn ($v) => $v !== null)
                    ->map(fn ($v) => (int) $v)
                    ->values()
                    ->all(),
                'user_ids' => $allRecipients
                    ->where('recipient_type', 'user')
                    ->pluck('user_id')
                    ->filter(fn ($v) => $v !== null)
                    ->map(fn ($v) => (int) $v)
                    ->values()
                    ->all(),
            ];
        }

        return $this->serialize($activity, $user, $userTeamIds, $targetIds);
    }

    /**
     * @param  array<int, int>  $userTeamIds
     * @param  array{team_ids: array<int, int>, user_ids: array<int, int>}|null  $targetIds
     * @return array<string, mixed>
     */
    private function serialize(Activity $a, User $user, array $userTeamIds, ?array $targetIds = null): array
    {
        $myRecipient = $a->relationLoaded('recipients') ? $a->recipients->first() : null;

        return [
            'id' => $a->id,
            'title' => $a->title,
            'description' => $a->description,
            'target_type' => $a->target_type,
            'target_team_id' => $a->target_team_id,
            'target_team_ids' => $targetIds['team_ids'] ?? ($a->target_team_id ? [(int) $a->target_team_id] : []),
            'target_team' => $a->targetTeam ? [
                'id' => $a->targetTeam->id,
                'code' => $a->targetTeam->code,
                'name' => $a->targetTeam->name,
            ] : null,
            'target_user_id' => $a->target_user_id,
            'target_user_ids' => $targetIds['user_ids'] ?? ($a->target_user_id ? [(int) $a->target_user_id] : []),
            'target_user' => $a->targetUser ? [
                'id' => $a->targetUser->id,
                'name' => $a->targetUser->employee?->name ?? $a->targetUser->email,
                'nip' => ($user->is_super_admin || $user->is_head || $user->isAdminOfTeam('sdm')) ? $a->targetUser->employee?->nip : null,
                'position' => $a->targetUser->employee?->position,
            ] : null,
            'priority' => $a->priority,
            'status' => $a->status,
            'closed_manually' => (bool) $a->closed_manually,
            'due_date' => $a->due_date?->format('Y-m-d'),
            'progress_note' => $a->progress_note,
            'evidence_url' => $a->evidence_url,
            'evidence_image_url' => $this->evidenceImageUrl($a->evidence_image_path),
            'completed_at' => $a->completed_at?->toISOString(),
            'completed_by_name' => $a->completedBy?->employee?->name,
            'creator_name' => $a->creator?->employee?->name ?? 'Kepala BPS',
            'creator_position' => $a->creator?->employee?->position,
            'recipients_total' => (int) ($a->recipients_total ?? 0),
            'recipients_done' => (int) ($a->recipients_done ?? 0),
            'recipients_in_progress' => (int) ($a->recipients_in_progress ?? 0),
            'recipients_open' => (int) ($a->recipients_open ?? 0),
            'is_assigned_to_me' => $myRecipient !== null,
            'my_recipient' => $myRecipient ? $this->serializeRecipient($myRecipient, $a) : null,
            'created_at' => $a->created_at?->toISOString(),
            'updated_at' => $a->updated_at?->toISOString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeRecipient(ActivityRecipient $r, Activity $activity): array
    {
        $startAt = $activity->created_at ?? $r->created_at;
        $durationSeconds = ($r->status === 'done' && $r->completed_at && $startAt)
            ? max(0, (int) $startAt->diffInSeconds($r->completed_at, false))
            : null;

        return [
            'id' => $r->id,
            'recipient_type' => $r->recipient_type,
            'user_id' => $r->user_id,
            'team_id' => $r->team_id,
            'label' => $r->recipient_type === 'team'
                ? ('Tim ' . ($r->team?->name ?? '-'))
                : ($r->user?->employee?->name ?? $r->user?->email ?? 'Pegawai'),
            'nip' => $r->user?->employee?->nip,
            'position' => $r->user?->employee?->position,
            'team_name' => $r->team?->name,
            'status' => $r->status,
            'progress_note' => $r->progress_note,
            'evidence_url' => $r->evidence_url,
            'evidence_image_url' => $this->evidenceImageUrl($r->evidence_image_path),
            'revision_note' => $r->revision_note,
            'completed_by_name' => $r->completedBy?->employee?->name ?? $r->completedBy?->email,
            'completed_at' => $r->completed_at?->toISOString(),
            'duration_seconds' => $durationSeconds,
        ];
    }

    private function cleanText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function evidenceImageUrl(?string $relativePath): ?string
    {
        if (! $relativePath) {
            return null;
        }

        return url('/storage/' . ltrim($relativePath, '/'));
    }

    /**
     * Resize (max 1280px) & re-encode uploaded evidence photo to WebP (q=78) or JPEG (q=80)
     * so server disk & bandwidth stay lightweight.
     */
    private function storeOptimizedEvidenceImage(UploadedFile $file): string
    {
        $dir = 'activity-evidences';
        $raw = @file_get_contents($file->getRealPath());

        if ($raw !== false && function_exists('imagecreatefromstring')) {
            $src = @imagecreatefromstring($raw);
            if ($src !== false) {
                $origW = imagesx($src);
                $origH = imagesy($src);
                $maxDim = 1280;

                if ($origW > $maxDim || $origH > $maxDim) {
                    $ratio = min($maxDim / $origW, $maxDim / $origH);
                    $newW = max(1, (int) round($origW * $ratio));
                    $newH = max(1, (int) round($origH * $ratio));
                    $canvas = imagecreatetruecolor($newW, $newH);
                    imagealphablending($canvas, false);
                    imagesavealpha($canvas, true);
                    imagecopyresampled($canvas, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
                    imagedestroy($src);
                    $src = $canvas;
                }

                $ext = function_exists('imagewebp') ? 'webp' : 'jpg';
                $relativePath = $dir . '/' . Str::uuid()->toString() . '.' . $ext;
                Storage::disk('public')->makeDirectory($dir);
                $absPath = Storage::disk('public')->path($relativePath);

                $saved = $ext === 'webp'
                    ? @imagewebp($src, $absPath, 78)
                    : @imagejpeg($src, $absPath, 80);

                imagedestroy($src);

                if ($saved && is_file($absPath)) {
                    return $relativePath;
                }
            }
        }

        return $file->store($dir, 'public');
    }

    private function deleteEvidenceImage(?string $relativePath): void
    {
        if (! $relativePath) {
            return;
        }
        $clean = ltrim($relativePath, '/');
        if (str_starts_with($clean, 'activity-evidences/')) {
            Storage::disk('public')->delete($clean);
        }
    }
}
