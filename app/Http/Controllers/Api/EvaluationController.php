<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEvaluationRequest;
use App\Models\EvaluationPeriod;
use App\Models\EvaluationResponse;
use App\Support\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class EvaluationController extends Controller
{
    public function periods(Request $request): JsonResponse
    {
        $userId = $request->user()?->id;
        $today = now()->toDateString();

        $submittedPeriodIds = $userId
            ? EvaluationResponse::query()
                ->where('user_id', $userId)
                ->pluck('evaluation_period_id')
                ->flip()
            : collect();

        $periods = EvaluationPeriod::query()
            ->withCount('responses')
            ->withAvg('responses as avg_access', 'access')
            ->withAvg('responses as avg_display', 'display')
            ->withAvg('responses as avg_ease', 'ease')
            ->withAvg('responses as avg_editing', 'editing')
            ->withAvg('responses as avg_features', 'features')
            ->orderByDesc('year')
            ->orderByDesc('opened_at')
            ->get()
            ->map(function (EvaluationPeriod $p) use ($today, $submittedPeriodIds) {
                $opened = $p->opened_at->toDateString();
                $closed = $p->closed_at?->toDateString();
                $isOpen = $opened <= $today && ($closed === null || $closed >= $today);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'year' => $p->year,
                    'opened_at' => $opened,
                    'closed_at' => $closed,
                    'is_open' => $isOpen,
                    'has_submitted' => $submittedPeriodIds->has($p->id),
                    'responses_count' => (int) ($p->responses_count ?? 0),
                    'avg_access' => $p->avg_access !== null ? round((float) $p->avg_access, 2) : null,
                    'avg_display' => $p->avg_display !== null ? round((float) $p->avg_display, 2) : null,
                    'avg_ease' => $p->avg_ease !== null ? round((float) $p->avg_ease, 2) : null,
                    'avg_editing' => $p->avg_editing !== null ? round((float) $p->avg_editing, 2) : null,
                    'avg_features' => $p->avg_features !== null ? round((float) $p->avg_features, 2) : null,
                ];
            });

        return response()->json(['data' => $periods]);
    }

    public function storePeriod(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'opened_at' => ['required', 'date'],
            'closed_at' => ['nullable', 'date', 'after_or_equal:opened_at'],
        ]);

        $period = new EvaluationPeriod($data);
        $this->authorize('create', $period);
        $period->save();

        return response()->json(['data' => $period], 201);
    }

    public function updatePeriod(Request $request, EvaluationPeriod $period): JsonResponse
    {
        $this->authorize('update', $period);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'year' => ['sometimes', 'integer', 'min:2020', 'max:2100'],
            'opened_at' => ['sometimes', 'date'],
            'closed_at' => ['nullable', 'date'],
        ]);

        $effectiveOpenedAt = $data['opened_at'] ?? $period->opened_at->toDateString();
        if (! empty($data['closed_at']) && $data['closed_at'] < $effectiveOpenedAt) {
            throw ValidationException::withMessages([
                'closed_at' => ['Tanggal tutup harus sama atau setelah tanggal buka.'],
            ]);
        }

        $period->update($data);

        return response()->json(['data' => $period]);
    }

    public function destroyPeriod(EvaluationPeriod $period): Response
    {
        $this->authorize('delete', $period);
        $period->delete();

        return response()->noContent();
    }

    public function responses(Request $request): JsonResponse
    {
        abort_unless(
            $request->user()->is_super_admin
            || $request->user()->is_head
            || $request->user()->isAdminOfTeam('evaluasi'),
            403
        );

        $search = trim((string) $request->query('q', ''));
        $responses = EvaluationResponse::query()
            ->with(['period:id,name,year', 'user:id,email,employee_id', 'user.employee:id,nip,name'])
            ->when($request->filled('evaluation_period_id'), fn ($q) => $q->where('evaluation_period_id', (int) $request->integer('evaluation_period_id')))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('comment', 'like', $like)
                        ->orWhereHas('period', fn ($p) => $p->where('name', 'like', $like))
                        ->orWhereHas('user', fn ($u) => $u->where('email', 'like', $like)
                            ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', $like)->orWhere('nip', 'like', $like)));
                });
            })
            ->orderByDesc('id')
            ->paginate(30);

        return response()->json($responses);
    }

    public function store(StoreEvaluationRequest $request): JsonResponse
    {
        $data = $request->validated();

        $period = EvaluationPeriod::findOrFail($data['evaluation_period_id']);
        $today = now()->toDateString();

        if ($period->opened_at->toDateString() > $today || ($period->closed_at && $period->closed_at->toDateString() < $today)) {
            return response()->json(['message' => 'Periode evaluasi sedang tidak dibuka.'], 422);
        }

        $exists = EvaluationResponse::query()
            ->where('evaluation_period_id', $period->id)
            ->where('user_id', $request->user()->id)
            ->exists();

        if ($exists) {
            return response()->json(['message' => 'Anda sudah mengisi evaluasi pada periode ini.'], 409);
        }

        $response = EvaluationResponse::create($data + ['user_id' => $request->user()->id]);
        ActivityLogger::log('evaluation.submit', $response, ['period_id' => $period->id]);

        return response()->json(['data' => $response->only(['id', 'evaluation_period_id', 'created_at'])], 201);
    }
}
