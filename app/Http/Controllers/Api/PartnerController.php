<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Partner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class PartnerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->integer('per_page', 30), 100));

        $partners = Partner::query()
            ->when($request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->when($request->filled('district'), fn ($q) => $q->where('district', $request->string('district')))
            ->when($request->filled('q'), function ($q) use ($request): void {
                $like = '%'.trim((string) $request->string('q')).'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->where('name', 'like', $like)
                        ->orWhere('sobat_id', 'like', $like)
                        ->orWhere('district', 'like', $like);
                });
            })
            ->orderBy('name')
            ->paginate($perPage);

        return response()->json($partners);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sobat_id' => ['required', 'string', 'max:30', 'unique:partners,sobat_id'],
            'name' => ['required', 'string', 'max:150'],
            'district' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $partner = new Partner($data);
        $this->authorize('create', $partner);
        $partner->save();

        return response()->json(['data' => $partner], 201);
    }

    public function update(Request $request, Partner $partner): JsonResponse
    {
        $this->authorize('update', $partner);

        $data = $request->validate([
            'sobat_id' => ['sometimes', 'string', 'max:30', Rule::unique('partners', 'sobat_id')->ignore($partner->id)],
            'name' => ['sometimes', 'string', 'max:150'],
            'district' => ['nullable', 'string', 'max:60'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $partner->update($data);

        return response()->json(['data' => $partner]);
    }

    public function destroy(Partner $partner): Response
    {
        $this->authorize('delete', $partner);
        $partner->delete();

        return response()->noContent();
    }
}
