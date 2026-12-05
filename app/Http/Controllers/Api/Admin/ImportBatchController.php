<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ImportBatch;
use App\Services\EmployeeImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImportBatchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->integer('per_page', 20), 50));

        $batches = ImportBatch::query()
            ->select([
                'id', 'user_id', 'filename', 'status', 'total_rows',
                'new_count', 'updated_count', 'error_count', 'missing_count',
                'credentials_downloaded_at', 'applied_at', 'created_at',
            ])
            ->with('user.employee:id,name')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json($batches);
    }

    public function store(Request $request, EmployeeImporter $importer): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120', 'mimes:csv,txt'],
        ]);

        $file = $request->file('file');
        $storedName = Str::uuid().'.csv';
        $path = $file->storeAs('private/imports', $storedName, 'local');

        $batch = ImportBatch::create([
            'user_id' => $request->user()->id,
            'filename' => mb_substr($file->getClientOriginalName(), 0, 200),
            'file_path' => $path,
            'file_hash' => hash_file('sha256', Storage::path($path)),
            'status' => 'previewed',
        ]);

        $summary = $importer->preview($batch);

        return response()->json([
            'batch' => $batch->fresh(),
            'summary' => $summary,
        ], 201);
    }

    public function show(ImportBatch $batch): JsonResponse
    {
        return response()->json([
            'data' => $batch->only([
                'id', 'filename', 'status', 'total_rows', 'new_count',
                'updated_count', 'error_count', 'missing_count', 'errors', 'missing',
                'credentials_downloaded_at', 'applied_at', 'created_at',
            ]) + [
                'has_credentials' => (bool) $batch->credentials_path && ! $batch->credentials_downloaded_at,
            ],
        ]);
    }

    public function apply(ImportBatch $batch, EmployeeImporter $importer): JsonResponse
    {
        $importer->apply($batch);
        $batch->refresh();

        return response()->json([
            'message' => 'Impor pegawai berhasil diterapkan.',
            'data' => [
                'id' => $batch->id,
                'status' => $batch->status,
                'applied_at' => $batch->applied_at?->toIso8601String(),
                'has_credentials' => (bool) $batch->credentials_path,
            ],
        ]);
    }

    public function downloadCredentials(ImportBatch $batch, EmployeeImporter $importer): Response
    {
        return $importer->downloadCredentials($batch);
    }
}
