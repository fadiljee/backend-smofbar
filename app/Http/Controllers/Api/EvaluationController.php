<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreEvaluationRequest;
use App\Models\EvaluationPeriod;
use App\Models\EvaluationResponse;
use App\Support\ActivityLogger;
use Illuminate\Http\JsonResponse;

class EvaluationController extends Controller
{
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
