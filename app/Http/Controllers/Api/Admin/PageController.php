<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class PageController extends Controller
{
    public function index(): JsonResponse
    {
        $pages = Page::query()
            ->with('team:id,code,name')
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $pages]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:2', 'unique:pages,code'],
            'slug' => ['required', 'string', 'max:60', 'unique:pages,slug'],
            'title' => ['required', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'in_more_menu' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
        ]);

        $page = Page::create($data);
        Cache::forget('pages:active');
        Cache::forget("page:{$page->slug}");

        return response()->json(['data' => $page->load('team:id,code,name')], 201);
    }

    public function update(Request $request, Page $page): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'size:2', Rule::unique('pages', 'code')->ignore($page->id)],
            'slug' => ['sometimes', 'string', 'max:60', Rule::unique('pages', 'slug')->ignore($page->id)],
            'title' => ['sometimes', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'in_more_menu' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
        ]);

        $oldSlug = $page->slug;
        $page->update($data);
        Cache::forget('pages:active');
        Cache::forget("page:{$oldSlug}");
        Cache::forget("page:{$page->slug}");

        return response()->json(['data' => $page->load('team:id,code,name')]);
    }

    public function destroy(Page $page): Response
    {
        $slug = $page->slug;
        $page->delete();
        Cache::forget('pages:active');
        Cache::forget("page:{$slug}");

        return response()->noContent();
    }
}
