<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LinkResource;
use App\Models\Link;
use App\Models\Page;
use App\Models\TeamCard;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class PageController extends Controller
{
    public function index(): JsonResponse
    {
        $pages = Cache::remember('pages:active', 600, fn () => Page::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['code', 'slug', 'title', 'subtitle', 'in_more_menu', 'sort_order'])
            ->toArray());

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

            $cards = $page->team
                ? TeamCard::query()
                    ->where('team_id', $page->team_id)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get(['id', 'section', 'title', 'description', 'display_config', 'sort_order', 'is_active'])
                : collect();

            $inactiveSections = $cards
                ->where('is_active', false)
                ->pluck('section')
                ->all();

            $links = $page->team
                ? Link::query()
                    ->where('team_id', $page->team_id)
                    ->where('is_active', true)
                    ->when(count($inactiveSections) > 0, fn ($q) => $q->whereNotIn('section', $inactiveSections))
                    ->orderBy('sort_order')
                    ->get()
                : collect();

            $groupedLinks = collect(LinkResource::collection($links)->resolve())
                ->groupBy('section')
                ->map(fn ($items) => $items->values()->all())
                ->all();

            return [
                'page' => $page->only(['code', 'slug', 'title', 'subtitle']),
                'cards' => $cards
                    ->where('is_active', true)
                    ->map(fn (TeamCard $c) => $c->only(['id', 'section', 'title', 'description', 'display_config', 'sort_order', 'is_active']))
                    ->values()
                    ->all(),
                'links' => $groupedLinks,
            ];
        });

        return response()->json($payload);
    }
}
