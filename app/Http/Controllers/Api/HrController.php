<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BestEmployeeAward;
use App\Models\DisciplineRecord;
use App\Models\PpnpnEvaluation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class HrController extends Controller
{
    public function disciplineIndex(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('sdm'), 403);

        $search = trim((string) $request->query('q', ''));
        $records = DisciplineRecord::query()
            ->with('employee:id,nip,name')
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->where('period', 'like', $like)
                        ->orWhere('type', 'like', $like)
                        ->orWhere('notes', 'like', $like)
                        ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $like)->orWhere('nip', 'like', $like));
                });
            })
            ->orderByDesc('period')
            ->paginate(30);

        return response()->json($records);
    }

    public function storeDiscipline(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'period' => ['required', 'date'],
            'type' => ['required', Rule::in(['terlambat', 'tidak_hadir', 'pulang_cepat', 'lainnya'])],
            'minutes' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'notes' => ['nullable', 'string'],
        ]);

        $record = new DisciplineRecord($data + ['recorded_by' => $request->user()->id]);
        $this->authorize('create', $record);
        $record->save();

        return response()->json(['data' => $record->load('employee:id,nip,name')], 201);
    }

    public function destroyDiscipline(DisciplineRecord $record): Response
    {
        $this->authorize('delete', $record);
        $record->delete();

        return response()->noContent();
    }

    public function awardsIndex(): JsonResponse
    {
        $awards = BestEmployeeAward::query()
            ->with('employee:id,name,position')
            ->orderByDesc('year')
            ->orderByDesc('quarter')
            ->orderBy('rank')
            ->get();

        return response()->json(['data' => $awards]);
    }

    public function storeAward(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => [
                'required',
                'integer',
                'exists:employees,id',
                Rule::unique('best_employee_awards', 'employee_id')
                    ->where('year', $request->input('year'))
                    ->where('quarter', $request->input('quarter')),
            ],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'quarter' => ['required', 'integer', 'between:1,4'],
            'score' => ['nullable', 'numeric', 'between:0,100'],
            'rank' => ['nullable', 'integer', 'min:1', 'max:255'],
        ], [
            'employee_id.unique' => 'Pegawai tersebut sudah memiliki penghargaan pada tahun dan triwulan yang sama.',
        ]);

        $award = new BestEmployeeAward($data);
        $this->authorize('create', $award);
        $award->save();

        return response()->json(['data' => $award->load('employee:id,name,position')], 201);
    }

    public function destroyAward(BestEmployeeAward $award): Response
    {
        $this->authorize('delete', $award);
        $award->delete();

        return response()->noContent();
    }

    public function ppnpnIndex(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('sdm'), 403);

        $search = trim((string) $request->query('q', ''));
        $evals = PpnpnEvaluation::query()
            ->with('employee:id,nip,name')
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->where('year', 'like', $like)
                        ->orWhere('notes', 'like', $like)
                        ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $like)->orWhere('nip', 'like', $like));
                });
            })
            ->orderByDesc('year')
            ->orderByDesc('semester')
            ->paginate(30);

        return response()->json($evals);
    }

    public function storePpnpn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'employee_id' => [
                'required',
                'integer',
                'exists:employees,id',
                Rule::unique('ppnpn_evaluations', 'employee_id')
                    ->where('year', $request->input('year'))
                    ->where('semester', $request->input('semester')),
            ],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'semester' => ['required', 'integer', 'between:1,2'],
            'scores' => ['required', 'array'],
            'final_score' => ['nullable', 'numeric', 'between:0,100'],
            'notes' => ['nullable', 'string'],
        ], [
            'employee_id.unique' => 'Evaluasi PPNPN pegawai tersebut sudah tercatat pada tahun dan semester yang sama.',
        ]);

        $eval = new PpnpnEvaluation($data + ['evaluator_id' => $request->user()->id]);
        $this->authorize('create', $eval);
        $eval->save();

        return response()->json(['data' => $eval->load('employee:id,nip,name')], 201);
    }

    public function destroyPpnpn(PpnpnEvaluation $evaluation): Response
    {
        $this->authorize('delete', $evaluation);
        $evaluation->delete();

        return response()->noContent();
    }
}
