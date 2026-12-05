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

class EvaluationController extends Controller
{
    public function periods(): JsonResponse
    {
        $periods = EvaluationPeriod::query()
            ->withCount('responses')
            ->orderByDesc('year')
            ->orderByDesc('opened_at')
            ->get();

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
        abort_unless($request->user()->isAdminOfTeam('evaluasi'), 403);

        $responses = EvaluationResponse::query()
            ->with(['period:id,name,year', 'user.employee:id,name'])
            ->when($request->filled('evaluation_period_id'), fn ($q) => $q->where('evaluation_period_id', (int) $request->integer('evaluation_period_id')))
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
