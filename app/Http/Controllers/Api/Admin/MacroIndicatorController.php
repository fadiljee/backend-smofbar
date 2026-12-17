<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\MacroIndicator;
use App\Support\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class MacroIndicatorController extends Controller
{
    public function index(): JsonResponse
    {
        $items = MacroIndicator::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:16'],
            'value' => ['required', 'string', 'max:40'],
            'label' => ['required', 'string', 'max:120'],
            'note' => ['required', 'string', 'max:80'],
            'period' => ['nullable', 'string', 'max:40'],
            'source_url' => ['nullable', 'url:http,https', 'max:1000'],
            'tone' => ['sometimes', Rule::in(['success', 'brand'])],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['code'] = strtoupper(trim($data['code']));
        if (array_key_exists('period', $data) && trim((string) $data['period']) === '') {
            $data['period'] = null;
        }
        if (array_key_exists('source_url', $data) && trim((string) $data['source_url']) === '') {
            $data['source_url'] = null;
        }

        $item = MacroIndicator::create($data);
        Cache::forget('macro_indicators:active');

        ActivityLogger::log('macro_indicator.create', $item, [
            'code' => $item->code,
            'value' => $item->value,
        ]);

        return response()->json(['data' => $item], 201);
    }

    public function update(Request $request, MacroIndicator $macroIndicator): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:16'],
            'value' => ['sometimes', 'string', 'max:40'],
            'label' => ['sometimes', 'string', 'max:120'],
            'note' => ['sometimes', 'string', 'max:80'],
            'period' => ['nullable', 'string', 'max:40'],
            'source_url' => ['nullable', 'url:http,https', 'max:1000'],
            'tone' => ['sometimes', Rule::in(['success', 'brand'])],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim($data['code']));
        }
        if (array_key_exists('period', $data) && trim((string) $data['period']) === '') {
            $data['period'] = null;
        }
        if (array_key_exists('source_url', $data) && trim((string) $data['source_url']) === '') {
            $data['source_url'] = null;
        }

        $macroIndicator->update($data);
        Cache::forget('macro_indicators:active');

        ActivityLogger::log('macro_indicator.update', $macroIndicator, [
            'code' => $macroIndicator->code,
            'value' => $macroIndicator->value,
        ]);

        return response()->json(['data' => $macroIndicator]);
    }

    public function destroy(MacroIndicator $macroIndicator): Response
    {
        ActivityLogger::log('macro_indicator.delete', $macroIndicator, [
            'code' => $macroIndicator->code,
            'label' => $macroIndicator->label,
        ]);

        $macroIndicator->delete();
        Cache::forget('macro_indicators:active');

        return response()->noContent();
    }
}
