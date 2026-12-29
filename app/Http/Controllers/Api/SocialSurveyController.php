<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SocialSurvey;
use App\Models\SocialSurveyAssignment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SocialSurveyController extends Controller
{
    private function ensureSosialAdmin(Request $request): void
    {
        abort_unless($request->user()->isAdminOfTeam('sosial'), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $includeAll = $request->boolean('all') && $request->user()->isAdminOfTeam('sosial');

        $surveys = SocialSurvey::query()
            ->when(! $includeAll, fn ($q) => $q->where('is_active', true))
            ->with(['assignments:id,social_survey_id,target,realisasi,approved_count'])
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->map(function (SocialSurvey $survey): array {
                $rows = $survey->assignments;
                $totalSls = $rows->count();
                $totalTarget = (int) $rows->sum('target');
                $totalRealisasi = (int) $rows->sum('realisasi');
                $totalApproved = (int) $rows->sum('approved_count');
                $completedSls = $rows->filter(fn ($r) => $r->target > 0 && $r->realisasi >= $r->target)->count();
                $percent = $totalTarget > 0 ? round(($totalRealisasi / $totalTarget) * 100, 2) : 0.0;
                $approvedPercent = $totalTarget > 0 ? round(($totalApproved / $totalTarget) * 100, 2) : 0.0;

                return [
                    'id' => $survey->id,
                    'code' => $survey->code,
                    'name' => $survey->name,
                    'period' => $survey->period,
                    'mode' => $survey->mode,
                    'description' => $survey->description,
                    'is_active' => $survey->is_active,
                    'sort_order' => $survey->sort_order,
                    'updated_at' => $survey->updated_at?->toIso8601String(),
                    'stats' => [
                        'total_sls' => $totalSls,
                        'total_target' => $totalTarget,
                        'total_realisasi' => $totalRealisasi,
                        'total_approved' => $totalApproved,
                        'completed_sls' => $completedSls,
                        'percent_realisasi' => $percent,
                        'percent_approved' => $approvedPercent,
                    ],
                ];
            });

        return response()->json(['data' => $surveys]);
    }

    public function show(Request $request, SocialSurvey $survey): JsonResponse
    {
        if (! $survey->is_active && ! $request->user()->isAdminOfTeam('sosial')) {
            abort(404);
        }

        $assignments = $survey->assignments()->get();

        return response()->json([
            'data' => [
                'survey' => [
                    'id' => $survey->id,
                    'code' => $survey->code,
                    'name' => $survey->name,
                    'period' => $survey->period,
                    'mode' => $survey->mode,
                    'description' => $survey->description,
                    'is_active' => $survey->is_active,
                    'sort_order' => $survey->sort_order,
                    'updated_at' => $survey->updated_at?->toIso8601String(),
                ],
                'summary' => $this->buildSummary($assignments),
                'assignments' => $assignments->map(fn (SocialSurveyAssignment $a) => $this->serializeAssignment($a)),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureSosialAdmin($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'code' => ['nullable', 'string', 'max:60', 'unique:social_surveys,code'],
            'period' => ['nullable', 'string', 'max:80'],
            'mode' => ['sometimes', Rule::in(['simple', 'fasih'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);

        $code = ! empty($data['code'])
            ? Str::slug($data['code'])
            : Str::slug($data['name'].(! empty($data['period']) ? '-'.$data['period'] : ''));

        if ($code === '') {
            $code = 'survei-sosial-'.time();
        }
        $baseCode = substr($code, 0, 52);
        $candidate = $baseCode;
        $suffix = 2;
        while (SocialSurvey::where('code', $candidate)->exists()) {
            $candidate = $baseCode.'-'.$suffix;
            $suffix++;
        }

        $survey = SocialSurvey::create([
            'code' => $candidate,
            'name' => trim($data['name']),
            'period' => isset($data['period']) ? trim($data['period']) : null,
            'mode' => $data['mode'] ?? 'simple',
            'description' => isset($data['description']) ? trim($data['description']) : null,
            'is_active' => $data['is_active'] ?? true,
            'sort_order' => $data['sort_order'] ?? 0,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['data' => $survey], 201);
    }

    public function update(Request $request, SocialSurvey $survey): JsonResponse
    {
        $this->ensureSosialAdmin($request);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:180'],
            'period' => ['nullable', 'string', 'max:80'],
            'mode' => ['sometimes', Rule::in(['simple', 'fasih'])],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);

        $survey->update($data);

        return response()->json(['data' => $survey]);
    }

    public function destroy(Request $request, SocialSurvey $survey): Response
    {
        $this->ensureSosialAdmin($request);
        $survey->delete();

        return response()->noContent();
    }

    public function importRows(Request $request, SocialSurvey $survey): JsonResponse
    {
        $this->ensureSosialAdmin($request);

        $data = $request->validate([
            'strategy' => ['sometimes', Rule::in(['replace', 'upsert'])],
            'rows' => ['required', 'array', 'min:1', 'max:1000'],
            'rows.*.kecamatan' => ['required', 'string', 'max:100'],
            'rows.*.desa' => ['nullable', 'string', 'max:120'],
            'rows.*.sls_code' => ['nullable', 'string', 'max:60'],
            'rows.*.sls_name' => ['nullable', 'string', 'max:180'],
            'rows.*.nks' => ['nullable', 'string', 'max:40'],
            'rows.*.ppl_name' => ['required', 'string', 'max:140'],
            'rows.*.pml_name' => ['nullable', 'string', 'max:140'],
            'rows.*.target' => ['required', 'integer', 'min:0', 'max:100000'],
            'rows.*.realisasi' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'rows.*.open_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'rows.*.draft_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'rows.*.submitted_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'rows.*.rejected_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'rows.*.approved_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'rows.*.notes' => ['nullable', 'string', 'max:300'],
        ]);

        $strategy = $data['strategy'] ?? 'replace';
        $inserted = 0;
        $updated = 0;

        DB::transaction(function () use ($survey, $data, $strategy, &$inserted, &$updated): void {
            if ($strategy === 'replace') {
                $survey->assignments()->delete();
            }

            $existingMap = $strategy === 'upsert'
                ? $survey->assignments()->get()->keyBy('row_key')
                : collect();

            foreach ($data['rows'] as $idx => $row) {
                $kecamatan = trim((string) $row['kecamatan']);
                $desa = isset($row['desa']) ? trim((string) $row['desa']) : null;
                $slsCode = isset($row['sls_code']) ? trim((string) $row['sls_code']) : null;
                $slsName = isset($row['sls_name']) ? trim((string) $row['sls_name']) : null;
                $nks = isset($row['nks']) ? trim((string) $row['nks']) : null;
                $pplName = trim((string) $row['ppl_name']);
                $pmlName = isset($row['pml_name']) ? trim((string) $row['pml_name']) : null;

                $target = max(0, (int) ($row['target'] ?? 0));
                $openCount = max(0, (int) ($row['open_count'] ?? 0));
                $draftCount = max(0, (int) ($row['draft_count'] ?? 0));
                $submittedCount = max(0, (int) ($row['submitted_count'] ?? 0));
                $rejectedCount = max(0, (int) ($row['rejected_count'] ?? 0));
                $approvedCount = max(0, (int) ($row['approved_count'] ?? 0));

                $realisasi = array_key_exists('realisasi', $row) && $row['realisasi'] !== null
                    ? max(0, (int) $row['realisasi'])
                    : ($survey->mode === 'fasih' ? ($submittedCount + $approvedCount + $rejectedCount) : 0);

                $rowKey = SocialSurveyAssignment::makeRowKey($kecamatan, $slsCode, $nks, $pplName, $desa);

                $payload = [
                    'social_survey_id' => $survey->id,
                    'row_key' => $rowKey,
                    'kecamatan' => $kecamatan,
                    'desa' => $desa !== '' ? $desa : null,
                    'sls_code' => $slsCode !== '' ? $slsCode : null,
                    'sls_name' => $slsName !== '' ? $slsName : null,
                    'nks' => $nks !== '' ? $nks : null,
                    'ppl_name' => $pplName,
                    'pml_name' => $pmlName !== '' ? $pmlName : null,
                    'target' => $target,
                    'realisasi' => $realisasi,
                    'open_count' => $openCount,
                    'draft_count' => $draftCount,
                    'submitted_count' => $submittedCount,
                    'rejected_count' => $rejectedCount,
                    'approved_count' => $approvedCount,
                    'notes' => isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : null,
                    'sort_order' => $idx + 1,
                ];

                if ($strategy === 'upsert' && $existingMap->has($rowKey)) {
                    /** @var SocialSurveyAssignment $existing */
                    $existing = $existingMap->get($rowKey);
                    $existing->update($payload);
                    $updated++;
                } else {
                    $created = SocialSurveyAssignment::create($payload);
                    if ($strategy === 'upsert') {
                        $existingMap->put($rowKey, $created);
                    }
                    $inserted++;
                }
            }

            $survey->touch();
        });

        return response()->json([
            'message' => "Impor selesai: {$inserted} baris baru, {$updated} baris diperbarui.",
            'inserted' => $inserted,
            'updated' => $updated,
        ]);
    }

    public function storeAssignment(Request $request, SocialSurvey $survey): JsonResponse
    {
        $this->ensureSosialAdmin($request);

        $data = $request->validate([
            'kecamatan' => ['required', 'string', 'max:100'],
            'desa' => ['nullable', 'string', 'max:120'],
            'sls_code' => ['nullable', 'string', 'max:60'],
            'sls_name' => ['nullable', 'string', 'max:180'],
            'nks' => ['nullable', 'string', 'max:40'],
            'ppl_name' => ['required', 'string', 'max:140'],
            'pml_name' => ['nullable', 'string', 'max:140'],
            'target' => ['required', 'integer', 'min:0', 'max:100000'],
            'realisasi' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'open_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'draft_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'submitted_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'rejected_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'approved_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $maxSort = (int) $survey->assignments()->max('sort_order');
        $assignment = SocialSurveyAssignment::create([
            ...$data,
            'social_survey_id' => $survey->id,
            'row_key' => SocialSurveyAssignment::makeRowKey(
                $data['kecamatan'],
                $data['sls_code'] ?? null,
                $data['nks'] ?? null,
                $data['ppl_name'],
                $data['desa'] ?? null
            ),
            'sort_order' => $maxSort + 1,
        ]);

        $survey->touch();
        $assignment->refresh();

        return response()->json(['data' => $this->serializeAssignment($assignment)], 201);
    }

    public function updateAssignment(Request $request, SocialSurveyAssignment $assignment): JsonResponse
    {
        $this->ensureSosialAdmin($request);

        $data = $request->validate([
            'kecamatan' => ['sometimes', 'string', 'max:100'],
            'desa' => ['nullable', 'string', 'max:120'],
            'sls_code' => ['nullable', 'string', 'max:60'],
            'sls_name' => ['nullable', 'string', 'max:180'],
            'nks' => ['nullable', 'string', 'max:40'],
            'ppl_name' => ['sometimes', 'string', 'max:140'],
            'pml_name' => ['nullable', 'string', 'max:140'],
            'target' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'realisasi' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'open_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'draft_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'submitted_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'rejected_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'approved_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:300'],
        ]);

        $assignment->fill($data);
        $assignment->row_key = SocialSurveyAssignment::makeRowKey(
            $assignment->kecamatan,
            $assignment->sls_code,
            $assignment->nks,
            $assignment->ppl_name,
            $assignment->desa
        );
        $assignment->save();
        $assignment->loadMissing('survey');
        $assignment->survey?->touch();

        return response()->json(['data' => $this->serializeAssignment($assignment)]);
    }

    public function bulkUpdateAssignments(Request $request, SocialSurvey $survey): JsonResponse
    {
        $this->ensureSosialAdmin($request);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.id' => ['required', 'integer'],
            'items.*.target' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.realisasi' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.open_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.draft_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.submitted_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.rejected_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.approved_count' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'items.*.notes' => ['nullable', 'string', 'max:300'],
        ]);

        $updated = 0;

        DB::transaction(function () use ($survey, $data, &$updated): void {
            $map = $survey->assignments()->get()->keyBy('id');
            foreach ($data['items'] as $item) {
                /** @var SocialSurveyAssignment|null $row */
                $row = $map->get((int) $item['id']);
                if (! $row) {
                    continue;
                }
                unset($item['id']);
                $row->update($item);
                $updated++;
            }
            $survey->touch();
        });

        return response()->json([
            'message' => "{$updated} baris progres mitra berhasil disimpan.",
            'updated' => $updated,
        ]);
    }

    public function destroyAssignment(Request $request, SocialSurveyAssignment $assignment): Response
    {
        $this->ensureSosialAdmin($request);
        $assignment->loadMissing('survey');
        $survey = $assignment->survey;
        $assignment->delete();
        $survey?->touch();

        return response()->noContent();
    }

    /**
     * @param  Collection<int, SocialSurveyAssignment>  $assignments
     * @return array<string, mixed>
     */
    private function buildSummary(Collection $assignments): array
    {
        $totalSls = $assignments->count();
        $totalTarget = (int) $assignments->sum('target');
        $totalRealisasi = (int) $assignments->sum('realisasi');
        $totalApproved = (int) $assignments->sum('approved_count');
        $percentRealisasi = $totalTarget > 0 ? round(($totalRealisasi / $totalTarget) * 100, 2) : 0.0;
        $percentApproved = $totalTarget > 0 ? round(($totalApproved / $totalTarget) * 100, 2) : 0.0;

        $completed = 0;
        $inProgress = 0;
        $notStarted = 0;

        foreach ($assignments as $row) {
            if ($row->target > 0 && $row->realisasi >= $row->target) {
                $completed++;
            } elseif ($row->realisasi > 0) {
                $inProgress++;
            } else {
                $notStarted++;
            }
        }

        $byKecamatan = $assignments
            ->groupBy(fn (SocialSurveyAssignment $a) => strtoupper(trim($a->kecamatan)))
            ->map(function (Collection $group, string $kec): array {
                $target = (int) $group->sum('target');
                $realisasi = (int) $group->sum('realisasi');
                $approved = (int) $group->sum('approved_count');

                return [
                    'kecamatan' => $kec,
                    'sls_count' => $group->count(),
                    'target' => $target,
                    'realisasi' => $realisasi,
                    'approved' => $approved,
                    'percent' => $target > 0 ? round(($realisasi / $target) * 100, 2) : 0.0,
                ];
            })
            ->sortByDesc('percent')
            ->values()
            ->all();

        $byPpl = $assignments
            ->groupBy(fn (SocialSurveyAssignment $a) => trim($a->ppl_name))
            ->map(function (Collection $group, string $ppl): array {
                $target = (int) $group->sum('target');
                $realisasi = (int) $group->sum('realisasi');
                $approved = (int) $group->sum('approved_count');

                return [
                    'ppl_name' => $ppl,
                    'pml_name' => $group->first()?->pml_name,
                    'kecamatan' => $group->first()?->kecamatan,
                    'sls_count' => $group->count(),
                    'target' => $target,
                    'realisasi' => $realisasi,
                    'approved' => $approved,
                    'percent' => $target > 0 ? round(($realisasi / $target) * 100, 2) : 0.0,
                    'percent_approved' => $target > 0 ? round(($approved / $target) * 100, 2) : 0.0,
                ];
            })
            ->sortByDesc('percent')
            ->values()
            ->all();

        return [
            'total_sls' => $totalSls,
            'total_target' => $totalTarget,
            'total_realisasi' => $totalRealisasi,
            'total_approved' => $totalApproved,
            'percent_realisasi' => $percentRealisasi,
            'percent_approved' => $percentApproved,
            'completed_count' => $completed,
            'in_progress_count' => $inProgress,
            'not_started_count' => $notStarted,
            'by_kecamatan' => $byKecamatan,
            'by_ppl' => $byPpl,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeAssignment(SocialSurveyAssignment $a): array
    {
        $percent = $a->target > 0 ? round(($a->realisasi / $a->target) * 100, 2) : 0.0;
        $percentApproved = $a->target > 0 ? round(($a->approved_count / $a->target) * 100, 2) : 0.0;

        return [
            'id' => $a->id,
            'social_survey_id' => $a->social_survey_id,
            'kecamatan' => $a->kecamatan,
            'desa' => $a->desa,
            'sls_code' => $a->sls_code,
            'sls_name' => $a->sls_name,
            'nks' => $a->nks,
            'ppl_name' => $a->ppl_name,
            'pml_name' => $a->pml_name,
            'target' => $a->target,
            'realisasi' => $a->realisasi,
            'open_count' => $a->open_count,
            'draft_count' => $a->draft_count,
            'submitted_count' => $a->submitted_count,
            'rejected_count' => $a->rejected_count,
            'approved_count' => $a->approved_count,
            'percent' => $percent,
            'percent_approved' => $percentApproved,
            'notes' => $a->notes,
            'updated_at' => $a->updated_at?->toIso8601String(),
        ];
    }
}
