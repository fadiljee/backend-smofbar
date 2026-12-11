<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MacroIndicator;
use Illuminate\Http\JsonResponse;

class MacroIndicatorController extends Controller
{
    public function index(): JsonResponse
    {
        $items = MacroIndicator::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $items]);
    }
}
