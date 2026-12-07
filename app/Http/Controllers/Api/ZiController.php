<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ZiEvidence;
use App\Models\ZiPillar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ZiController extends Controller
{
    public function pillars(Request $request): JsonResponse
    {
        $pillars = ZiPillar::query()
            ->with(['evidences' => fn ($q) => $q->when($request->filled('year'), fn ($x) => $x->where('year', (int) $request->integer('year')))])
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $pillars]);
    }

    public function storePillar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['pemenuhan', 'reform'])],
            'name' => ['required', 'string', 'max:150'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
        ]);

        $pillar = new ZiPillar($data);
        $this->authorize('create', $pillar);
        $pillar->save();

        return response()->json(['data' => $pillar], 201);
    }

    public function destroyPillar(ZiPillar $pillar): Response
    {
        $this->authorize('delete', $pillar);
        $pillar->delete();

        return response()->noContent();
    }

    public function storeEvidence(Request $request): JsonResponse
    {
        $data = $request->validate([
            'zi_pillar_id' => ['required', 'integer', 'exists:zi_pillars,id'],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'title' => ['required', 'string', 'max:200'],
            'url' => ['nullable', 'url:http,https', 'max:1000'],
            'status' => ['sometimes', Rule::in(['draft', 'review', 'final'])],
        ]);

        $evidence = new ZiEvidence($data);
        $this->authorize('create', $evidence);
        $evidence->save();

        return response()->json(['data' => $evidence], 201);
    }

    public function updateEvidence(Request $request, ZiEvidence $evidence): JsonResponse
    {
        $this->authorize('update', $evidence);

        $data = $request->validate([
            'zi_pillar_id' => ['sometimes', 'integer', 'exists:zi_pillars,id'],
            'year' => ['sometimes', 'integer', 'min:2020', 'max:2100'],
            'title' => ['sometimes', 'string', 'max:200'],
            'url' => ['nullable', 'url:http,https', 'max:1000'],
            'status' => ['sometimes', Rule::in(['draft', 'review', 'final'])],
        ]);

        $evidence->update($data);

        return response()->json(['data' => $evidence]);
    }

    public function destroyEvidence(ZiEvidence $evidence): Response
    {
        $this->authorize('delete', $evidence);
        $evidence->delete();

        return response()->noContent();
    }
}
