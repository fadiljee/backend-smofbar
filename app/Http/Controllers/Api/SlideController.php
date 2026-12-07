<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Slide;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class SlideController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $slides = Slide::query()
            ->when($request->filled('context'), fn ($q) => $q->where('context', $request->string('context')))
            ->when(! $request->boolean('all'), fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')
            ->get();

        return response()->json(['data' => $slides]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'context' => ['required', Rule::in(['potret', 'distribusi_dokumentasi', 'distribusi_inflasi'])],
            'title' => ['required', 'string', 'max:200'],
            'caption' => ['nullable', 'string', 'max:500'],
            'image_url' => ['required', 'url:http,https', 'max:1000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $slide = new Slide($data);
        $this->authorize('create', $slide);
        $slide->save();

        return response()->json(['data' => $slide], 201);
    }

    public function update(Request $request, Slide $slide): JsonResponse
    {
        $this->authorize('update', $slide);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'caption' => ['nullable', 'string', 'max:500'],
            'image_url' => ['sometimes', 'url:http,https', 'max:1000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $slide->update($data);

        return response()->json(['data' => $slide]);
    }

    public function destroy(Slide $slide): Response
    {
        $this->authorize('delete', $slide);
        $slide->delete();

        return response()->noContent();
    }
}
