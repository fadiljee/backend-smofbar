<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LinkResource;
use App\Models\Link;
use App\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class PageController extends Controller
{
    public function index(): JsonResponse
    {
        $pages = Page::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['code', 'slug', 'title', 'subtitle', 'in_more_menu', 'sort_order']);

        return response()->json(['data' => $pages]);
    }

    public function show(string $slug): JsonResponse
    {
        $payload = Cache::remember("page:{$slug}", 600, function () use ($slug) {
            $page = Page::query()
                ->where('slug', $slug)
                ->where('is_active', true)
                ->with('team')
                ->firstOrFail();

            $links = $page->team
                ? Link::query()
                    ->where('team_id', $page->team_id)
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get()
                : collect();

            $groupedLinks = collect(LinkResource::collection($links)->resolve())
                ->groupBy('section')
                ->map(fn ($items) => $items->values()->all())
                ->all();

            return [
                'page' => $page->only(['code', 'slug', 'title', 'subtitle']),
                'links' => $groupedLinks,
            ];
        });

        return response()->json($payload);
    }
}
