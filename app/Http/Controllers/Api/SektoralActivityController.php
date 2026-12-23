<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SektoralActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SektoralActivityController extends Controller
{
    private function ensurePssAdmin(Request $request): void
    {
        abort_unless($request->user()->isAdminOfTeam('pss'), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $dbYears = SektoralActivity::query()
            ->select('batch_year')
            ->distinct()
            ->orderByDesc('batch_year')
            ->pluck('batch_year')
            ->map(fn ($y) => (int) $y)
            ->all();

        $availableYears = array_values(array_unique(array_merge([2027], $dbYears)));
        rsort($availableYears);

        $requestedYear = $request->integer('batch_year');
        $batchYear = $requestedYear > 0 ? $requestedYear : ($availableYears[0] ?? 2027);

        if (! in_array($batchYear, $availableYears, true)) {
            $availableYears[] = $batchYear;
            rsort($availableYears);
        }

        $items = SektoralActivity::query()
            ->where('batch_year', $batchYear)
            ->with('updatedByUser.employee:id,name')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => [
                'batch_year' => $batchYear,
                'available_years' => $availableYears,
                'summary' => $this->buildSummary($items),
                'items' => $items->map(fn (SektoralActivity $item) => $this->serialize($item))->values(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensurePssAdmin($request);

        $data = $this->validateItem($request, false);
        $batchYear = (int) ($data['batch_year'] ?? 2027);

        $klPemda = SektoralActivity::normalizeKlPemda($data['kl_pemda']);
        $klCategory = $data['kl_category'] ?? SektoralActivity::inferKlCategory($klPemda);
        $producerUnit = SektoralActivity::normalizeProducerUnit($data['producer_unit']);
        $period = SektoralActivity::normalizePeriod($data['period'] ?? null);

        $maxSort = (int) SektoralActivity::where('batch_year', $batchYear)->max('sort_order');

        $activity = SektoralActivity::create([
            'batch_year' => $batchYear,
            'row_number' => $data['row_number'] ?? null,
            'kl_pemda' => $klPemda,
            'kl_category' => $klCategory,
            'producer_unit' => $producerUnit,
            'division' => $data['division'] ?? null,
            'title' => trim($data['title']),
            'period' => $period,
            'last_activity_year' => $data['last_activity_year'] ?? null,
            'collection_method' => $data['collection_method'] ?? null,
            'main_indicator' => $data['main_indicator'] ?? null,
            'is_priority' => $data['is_priority'] ?? null,
            'data_utilization' => $data['data_utilization'] ?? null,
            'active_2026' => $data['active_2026'] ?? null,
            'latest_year' => $data['latest_year'] ?? null,
            'planned_2027' => $data['planned_2027'] ?? null,
            'romantik_pengajuan' => (bool) ($data['romantik_pengajuan'] ?? false),
            'romantik_rekomendasi' => (bool) ($data['romantik_rekomendasi'] ?? false),
            'romantik_komitmen' => (bool) ($data['romantik_komitmen'] ?? false),
            'metadata_input' => (bool) ($data['metadata_input'] ?? false),
            'metadata_perinda' => (bool) ($data['metadata_perinda'] ?? false),
            'metadata_sirusa' => (bool) ($data['metadata_sirusa'] ?? false),
            'metadata_url' => $data['metadata_url'] ?? null,
            'is_new_romantik' => (bool) ($data['is_new_romantik'] ?? false),
            'notes' => $data['notes'] ?? null,
            'sort_order' => $data['sort_order'] ?? ($maxSort + 1),
            'updated_by' => $request->user()->id,
        ]);

        $activity->load('updatedByUser.employee:id,name');

        return response()->json(['data' => $this->serialize($activity)], 201);
    }

    public function update(Request $request, SektoralActivity $activity): JsonResponse
    {
        $this->ensurePssAdmin($request);

        $data = $this->validateItem($request, true);

        if (array_key_exists('kl_pemda', $data) && $data['kl_pemda'] !== null) {
            $data['kl_pemda'] = SektoralActivity::normalizeKlPemda($data['kl_pemda']);
            if (! array_key_exists('kl_category', $data)) {
                $data['kl_category'] = SektoralActivity::inferKlCategory($data['kl_pemda']);
            }
        }
        if (array_key_exists('producer_unit', $data) && $data['producer_unit'] !== null) {
            $data['producer_unit'] = SektoralActivity::normalizeProducerUnit($data['producer_unit']);
        }
        if (array_key_exists('period', $data)) {
            $data['period'] = SektoralActivity::normalizePeriod($data['period']);
        }
        if (array_key_exists('title', $data) && $data['title'] !== null) {
            $data['title'] = trim($data['title']);
        }

        $data['updated_by'] = $request->user()->id;
        $activity->update($data);
        $activity->load('updatedByUser.employee:id,name');

        return response()->json(['data' => $this->serialize($activity)]);
    }

    public function bulkUpdate(Request $request): JsonResponse
    {
        $this->ensurePssAdmin($request);

        $payload = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.id' => ['required', 'integer', 'exists:sektoral_activities,id'],
            'items.*.planned_2027' => ['sometimes', 'nullable', 'boolean'],
            'items.*.active_2026' => ['sometimes', 'nullable', Rule::in(['Ya', 'Tidak', 'Duplikat'])],
            'items.*.romantik_pengajuan' => ['sometimes', 'boolean'],
            'items.*.romantik_rekomendasi' => ['sometimes', 'boolean'],
            'items.*.romantik_komitmen' => ['sometimes', 'boolean'],
            'items.*.metadata_input' => ['sometimes', 'boolean'],
            'items.*.metadata_perinda' => ['sometimes', 'boolean'],
            'items.*.metadata_sirusa' => ['sometimes', 'boolean'],
            'items.*.metadata_url' => ['sometimes', 'nullable', 'url:http,https', 'max:1000'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $userId = $request->user()->id;
        $updated = 0;

        DB::transaction(function () use ($payload, $userId, &$updated): void {
            $ids = collect($payload['items'])->pluck('id')->all();
            $existing = SektoralActivity::whereIn('id', $ids)->get()->keyBy('id');

            foreach ($payload['items'] as $row) {
                $model = $existing->get($row['id']);
                if (! $model) {
                    continue;
                }
                unset($row['id']);
                $row['updated_by'] = $userId;
                $model->update($row);
                $updated++;
            }
        });

        return response()->json(['updated' => $updated]);
    }

    public function import(Request $request): JsonResponse
    {
        $this->ensurePssAdmin($request);

        $payload = $request->validate([
            'batch_year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'strategy' => ['required', Rule::in(['replace', 'append'])],
            'rows' => ['required', 'array', 'min:1', 'max:2000'],
            'rows.*.row_number' => ['nullable', 'integer', 'min:1'],
            'rows.*.kl_pemda' => ['nullable', 'string', 'max:200'],
            'rows.*.kl_category' => ['nullable', Rule::in(['pemda', 'vertikal'])],
            'rows.*.producer_unit' => ['required', 'string', 'max:240'],
            'rows.*.division' => ['nullable', 'string', 'max:200'],
            'rows.*.title' => ['required', 'string', 'max:320'],
            'rows.*.period' => ['nullable', 'string', 'max:40'],
            'rows.*.last_activity_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'rows.*.collection_method' => ['nullable', 'integer', 'in:1,2,3,4'],
            'rows.*.main_indicator' => ['nullable', 'string', 'max:300'],
            'rows.*.is_priority' => ['nullable', 'boolean'],
            'rows.*.data_utilization' => ['nullable', 'integer', 'in:1,2,3'],
            'rows.*.active_2026' => ['nullable', Rule::in(['Ya', 'Tidak', 'Duplikat'])],
            'rows.*.latest_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'rows.*.planned_2027' => ['nullable', 'boolean'],
            'rows.*.romantik_pengajuan' => ['sometimes', 'boolean'],
            'rows.*.romantik_rekomendasi' => ['sometimes', 'boolean'],
            'rows.*.romantik_komitmen' => ['sometimes', 'boolean'],
            'rows.*.metadata_input' => ['sometimes', 'boolean'],
            'rows.*.metadata_perinda' => ['sometimes', 'boolean'],
            'rows.*.metadata_sirusa' => ['sometimes', 'boolean'],
            'rows.*.metadata_url' => ['nullable', 'url:http,https', 'max:1000'],
            'rows.*.is_new_romantik' => ['sometimes', 'boolean'],
            'rows.*.notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $batchYear = (int) $payload['batch_year'];
        $userId = $request->user()->id;
        $imported = 0;

        DB::transaction(function () use ($payload, $batchYear, $userId, &$imported): void {
            if ($payload['strategy'] === 'replace') {
                SektoralActivity::where('batch_year', $batchYear)->delete();
                $sortOrder = 0;
            } else {
                $sortOrder = (int) SektoralActivity::where('batch_year', $batchYear)->max('sort_order');
            }

            foreach ($payload['rows'] as $row) {
                $sortOrder++;
                $klPemda = SektoralActivity::normalizeKlPemda((string) ($row['kl_pemda'] ?? ''));
                $klCategory = $row['kl_category'] ?? SektoralActivity::inferKlCategory($klPemda);
                $producerUnit = SektoralActivity::normalizeProducerUnit($row['producer_unit']);
                $period = SektoralActivity::normalizePeriod($row['period'] ?? null);

                SektoralActivity::create([
                    'batch_year' => $batchYear,
                    'row_number' => $row['row_number'] ?? null,
                    'kl_pemda' => mb_substr($klPemda, 0, 200),
                    'kl_category' => $klCategory,
                    'producer_unit' => mb_substr($producerUnit, 0, 240),
                    'division' => isset($row['division']) && trim($row['division']) !== '' ? mb_substr(trim($row['division']), 0, 200) : null,
                    'title' => mb_substr(trim($row['title']), 0, 320),
                    'period' => $period !== null ? mb_substr($period, 0, 40) : null,
                    'last_activity_year' => $row['last_activity_year'] ?? null,
                    'collection_method' => $row['collection_method'] ?? null,
                    'main_indicator' => isset($row['main_indicator']) && trim($row['main_indicator']) !== '' ? mb_substr(trim($row['main_indicator']), 0, 300) : null,
                    'is_priority' => $row['is_priority'] ?? null,
                    'data_utilization' => $row['data_utilization'] ?? null,
                    'active_2026' => $row['active_2026'] ?? null,
                    'latest_year' => $row['latest_year'] ?? null,
                    'planned_2027' => $row['planned_2027'] ?? null,
                    'romantik_pengajuan' => (bool) ($row['romantik_pengajuan'] ?? false),
                    'romantik_rekomendasi' => (bool) ($row['romantik_rekomendasi'] ?? false),
                    'romantik_komitmen' => (bool) ($row['romantik_komitmen'] ?? false),
                    'metadata_input' => (bool) ($row['metadata_input'] ?? false),
                    'metadata_perinda' => (bool) ($row['metadata_perinda'] ?? false),
                    'metadata_sirusa' => (bool) ($row['metadata_sirusa'] ?? false),
                    'metadata_url' => $row['metadata_url'] ?? null,
                    'is_new_romantik' => (bool) ($row['is_new_romantik'] ?? (($row['row_number'] ?? null) === null)),
                    'notes' => isset($row['notes']) && trim($row['notes']) !== '' ? trim($row['notes']) : null,
                    'sort_order' => $sortOrder,
                    'updated_by' => $userId,
                ]);
                $imported++;
            }
        });

        return response()->json([
            'imported' => $imported,
            'batch_year' => $batchYear,
        ]);
    }

    public function destroy(Request $request, SektoralActivity $activity): Response
    {
        $this->ensurePssAdmin($request);
        $activity->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateItem(Request $request, bool $partial): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'batch_year' => ['sometimes', 'integer', 'min:2020', 'max:2100'],
            'row_number' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'kl_pemda' => [$req, 'string', 'max:200'],
            'kl_category' => ['sometimes', Rule::in(['pemda', 'vertikal'])],
            'producer_unit' => [$req, 'string', 'max:240'],
            'division' => ['sometimes', 'nullable', 'string', 'max:200'],
            'title' => [$req, 'string', 'max:320'],
            'period' => ['sometimes', 'nullable', 'string', 'max:40'],
            'last_activity_year' => ['sometimes', 'nullable', 'integer', 'min:2000', 'max:2100'],
            'collection_method' => ['sometimes', 'nullable', 'integer', 'in:1,2,3,4'],
            'main_indicator' => ['sometimes', 'nullable', 'string', 'max:300'],
            'is_priority' => ['sometimes', 'nullable', 'boolean'],
            'data_utilization' => ['sometimes', 'nullable', 'integer', 'in:1,2,3'],
            'active_2026' => ['sometimes', 'nullable', Rule::in(['Ya', 'Tidak', 'Duplikat'])],
            'latest_year' => ['sometimes', 'nullable', 'integer', 'min:2000', 'max:2100'],
            'planned_2027' => ['sometimes', 'nullable', 'boolean'],
            'romantik_pengajuan' => ['sometimes', 'boolean'],
            'romantik_rekomendasi' => ['sometimes', 'boolean'],
            'romantik_komitmen' => ['sometimes', 'boolean'],
            'metadata_input' => ['sometimes', 'boolean'],
            'metadata_perinda' => ['sometimes', 'boolean'],
            'metadata_sirusa' => ['sometimes', 'boolean'],
            'metadata_url' => ['sometimes', 'nullable', 'url:http,https', 'max:1000'],
            'is_new_romantik' => ['sometimes', 'boolean'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);
    }

    /**
     * @param  Collection<int, SektoralActivity>  $items
     * @return array<string, int|float>
     */
    private function buildSummary(Collection $items): array
    {
        $total = $items->count();
        $duplicates = $items->filter(fn (SektoralActivity $i) => $i->active_2026 === 'Duplikat');
        $effective = $items->reject(fn (SektoralActivity $i) => $i->active_2026 === 'Duplikat');
        $effectiveCount = $effective->count();

        $totalOpd = $effective->pluck('producer_unit')->unique()->count();
        $pemdaCount = $effective->where('kl_category', 'pemda')->count();
        $vertikalCount = $effective->where('kl_category', 'vertikal')->count();
        $priorityCount = $effective->where('is_priority', true)->count();
        $priorityIncomplete = $effective->filter(
            fn (SektoralActivity $i) => $i->is_priority === true && ($i->romantikProgress() < 3 || $i->metadataProgress() < 3)
        )->count();

        $plannedYes = $effective->filter(fn (SektoralActivity $i) => $i->planned_2027 === true)->count();
        $plannedNo = $effective->filter(fn (SektoralActivity $i) => $i->planned_2027 === false)->count();
        $plannedUnset = $effective->filter(fn (SektoralActivity $i) => $i->planned_2027 === null)->count();

        $romDone = $effective->filter(fn (SektoralActivity $i) => $i->romantikProgress() === 3)->count();
        $romProg = $effective->filter(fn (SektoralActivity $i) => $i->romantikProgress() > 0 && $i->romantikProgress() < 3)->count();
        $romNone = $effective->filter(fn (SektoralActivity $i) => $i->romantikProgress() === 0)->count();
        $romStepsDone = (int) $effective->sum(fn (SektoralActivity $i) => $i->romantikProgress());
        $romStepsTotal = $effectiveCount * 3;

        $metaDone = $effective->filter(fn (SektoralActivity $i) => $i->metadataProgress() === 3)->count();
        $metaProg = $effective->filter(fn (SektoralActivity $i) => $i->metadataProgress() > 0 && $i->metadataProgress() < 3)->count();
        $metaNone = $effective->filter(fn (SektoralActivity $i) => $i->metadataProgress() === 0)->count();
        $metaStepsDone = (int) $effective->sum(fn (SektoralActivity $i) => $i->metadataProgress());
        $metaStepsTotal = $effectiveCount * 3;
        $metaWithLink = $effective->filter(fn (SektoralActivity $i) => ! empty($i->metadata_url))->count();

        return [
            'total_activities' => $total,
            'effective_activities' => $effectiveCount,
            'duplicate_count' => $duplicates->count(),
            'total_opd' => $totalOpd,
            'pemda_count' => $pemdaCount,
            'vertikal_count' => $vertikalCount,
            'priority_count' => $priorityCount,
            'priority_incomplete_count' => $priorityIncomplete,
            'planned_2027_yes' => $plannedYes,
            'planned_2027_no' => $plannedNo,
            'planned_2027_unset' => $plannedUnset,
            'romantik_done' => $romDone,
            'romantik_progress' => $romProg,
            'romantik_none' => $romNone,
            'romantik_steps_done' => $romStepsDone,
            'romantik_steps_total' => $romStepsTotal,
            'romantik_percent' => $romStepsTotal > 0 ? round(($romStepsDone / $romStepsTotal) * 100, 1) : 0.0,
            'metadata_done' => $metaDone,
            'metadata_progress' => $metaProg,
            'metadata_none' => $metaNone,
            'metadata_steps_done' => $metaStepsDone,
            'metadata_steps_total' => $metaStepsTotal,
            'metadata_percent' => $metaStepsTotal > 0 ? round(($metaStepsDone / $metaStepsTotal) * 100, 1) : 0.0,
            'metadata_with_link' => $metaWithLink,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(SektoralActivity $item): array
    {
        return [
            'id' => $item->id,
            'batch_year' => $item->batch_year,
            'row_number' => $item->row_number,
            'kl_pemda' => $item->kl_pemda,
            'kl_category' => $item->kl_category,
            'producer_unit' => $item->producer_unit,
            'division' => $item->division,
            'title' => $item->title,
            'period' => $item->period,
            'last_activity_year' => $item->last_activity_year,
            'collection_method' => $item->collection_method,
            'main_indicator' => $item->main_indicator,
            'is_priority' => $item->is_priority,
            'data_utilization' => $item->data_utilization,
            'active_2026' => $item->active_2026,
            'latest_year' => $item->latest_year,
            'planned_2027' => $item->planned_2027,
            'romantik_pengajuan' => $item->romantik_pengajuan,
            'romantik_rekomendasi' => $item->romantik_rekomendasi,
            'romantik_komitmen' => $item->romantik_komitmen,
            'romantik_progress' => $item->romantikProgress(),
            'metadata_input' => $item->metadata_input,
            'metadata_perinda' => $item->metadata_perinda,
            'metadata_sirusa' => $item->metadata_sirusa,
            'metadata_progress' => $item->metadataProgress(),
            'metadata_url' => $item->metadata_url,
            'is_new_romantik' => $item->is_new_romantik,
            'notes' => $item->notes,
            'sort_order' => $item->sort_order,
            'updated_by_name' => $item->updatedByUser?->employee?->name,
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];
    }
}
