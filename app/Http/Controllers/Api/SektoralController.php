<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BimtekArchive;
use App\Models\SektoralAgenda;
use App\Models\SektoralModule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SektoralController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'agendas' => SektoralAgenda::orderByDesc('year')->orderBy('series')->get(),
            'modules' => SektoralModule::orderBy('sort_order')->get(),
            'bimtek_archives' => BimtekArchive::orderByDesc('year')->orderByDesc('held_at')->get(),
        ]);
    }

    public function storeAgenda(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'series' => ['required', 'integer', 'min:1', 'max:255'],
            'title' => ['required', 'string', 'max:200'],
            'scheduled_at' => ['nullable', 'date'],
            'zoom_url' => ['nullable', 'url:http,https', 'max:1000'],
            'attendance_url' => ['nullable', 'url:http,https', 'max:1000'],
            'certificate_url' => ['nullable', 'url:http,https', 'max:1000'],
        ]);

        $agenda = new SektoralAgenda($data);
        $this->authorize('create', $agenda);
        $agenda->save();

        return response()->json(['data' => $agenda], 201);
    }

    public function updateAgenda(Request $request, SektoralAgenda $agenda): JsonResponse
    {
        $this->authorize('update', $agenda);

        $data = $request->validate([
            'year' => ['sometimes', 'integer', 'min:2020', 'max:2100'],
            'series' => ['sometimes', 'integer', 'min:1', 'max:255'],
            'title' => ['sometimes', 'string', 'max:200'],
            'scheduled_at' => ['nullable', 'date'],
            'zoom_url' => ['nullable', 'url:http,https', 'max:1000'],
            'attendance_url' => ['nullable', 'url:http,https', 'max:1000'],
            'certificate_url' => ['nullable', 'url:http,https', 'max:1000'],
        ]);

        $agenda->update($data);

        return response()->json(['data' => $agenda]);
    }

    public function destroyAgenda(SektoralAgenda $agenda): Response
    {
        $this->authorize('delete', $agenda);
        $agenda->delete();

        return response()->noContent();
    }

    public function storeModule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'url' => ['nullable', 'url:http,https', 'max:1000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
        ]);

        $module = new SektoralModule($data);
        $this->authorize('create', $module);
        $module->save();

        return response()->json(['data' => $module], 201);
    }

    public function updateModule(Request $request, SektoralModule $module): JsonResponse
    {
        $this->authorize('update', $module);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'url' => ['nullable', 'url:http,https', 'max:1000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
        ]);

        $module->update($data);

        return response()->json(['data' => $module]);
    }

    public function destroyModule(SektoralModule $module): Response
    {
        $this->authorize('delete', $module);
        $module->delete();

        return response()->noContent();
    }

    public function storeBimtek(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'title' => ['required', 'string', 'max:200'],
            'url' => ['nullable', 'url:http,https', 'max:1000'],
            'held_at' => ['nullable', 'date'],
        ]);

        $archive = new BimtekArchive($data);
        $this->authorize('create', $archive);
        $archive->save();

        return response()->json(['data' => $archive], 201);
    }

    public function destroyBimtek(BimtekArchive $bimtek): Response
    {
        $this->authorize('delete', $bimtek);
        $bimtek->delete();

        return response()->noContent();
    }
}
