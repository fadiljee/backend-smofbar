<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Innovation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class InnovationController extends Controller
{
    public function index(): JsonResponse
    {
        $items = Cache::remember('innovations:active', 600, function () {
            return Innovation::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get([
                    'id',
                    'slug',
                    'code',
                    'name',
                    'category',
                    'description',
                    'href',
                    'internal_page_id',
                    'logo_src',
                    'icon_key',
                    'is_flagship',
                    'flagship_style',
                    'highlights',
                    'sort_order',
                ])
                ->toArray();
        });

        return response()->json(['data' => $items]);
    }
}
