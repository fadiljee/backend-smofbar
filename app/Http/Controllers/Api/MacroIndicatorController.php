<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MacroIndicator;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class MacroIndicatorController extends Controller
{
    public function index(): JsonResponse
    {
        $items = Cache::remember('macro_indicators:active', 600, fn () => MacroIndicator::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->toArray());

        return response()->json(['data' => $items]);
    }
}
