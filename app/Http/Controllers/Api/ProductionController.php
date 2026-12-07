<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ProductionPillar;
use App\Models\ProductionSurvey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProductionController extends Controller
{
    public function pillars(): JsonResponse
    {
        $pillars = ProductionPillar::query()
            ->with(['surveys' => fn ($q) => $q->orderBy('name')])
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $pillars]);
    }

    public function storePillar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
        ]);

        $pillar = new ProductionPillar($data);
        $this->authorize('create', $pillar);
        $pillar->save();

        return response()->json(['data' => $pillar], 201);
    }

    public function updatePillar(Request $request, ProductionPillar $pillar): JsonResponse
    {
        $this->authorize('update', $pillar);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
        ]);

        $pillar->update($data);

        return response()->json(['data' => $pillar]);
    }

    public function destroyPillar(ProductionPillar $pillar): Response
    {
        $this->authorize('delete', $pillar);
        $pillar->delete();

        return response()->noContent();
    }

    public function storeSurvey(Request $request): JsonResponse
    {
        $data = $request->validate([
            'production_pillar_id' => ['required', 'integer', 'exists:production_pillars,id'],
            'code' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:200'],
            'url' => ['nullable', 'url:http,https', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $survey = new ProductionSurvey($data);
        $this->authorize('create', $survey);
        $survey->save();

        return response()->json(['data' => $survey], 201);
    }

    public function updateSurvey(Request $request, ProductionSurvey $survey): JsonResponse
    {
        $this->authorize('update', $survey);

        $data = $request->validate([
            'production_pillar_id' => ['sometimes', 'integer', 'exists:production_pillars,id'],
            'code' => ['nullable', 'string', 'max:30'],
            'name' => ['sometimes', 'string', 'max:200'],
            'url' => ['nullable', 'url:http,https', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $survey->update($data);

        return response()->json(['data' => $survey]);
    }

    public function destroySurvey(ProductionSurvey $survey): Response
    {
        $this->authorize('delete', $survey);
        $survey->delete();

        return response()->noContent();
    }
}
