<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Slide;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SlideController extends Controller
{
    private const ALLOWED_CONTEXTS = [
        'potret',
        'struktur_tim',
        'distribusi_dokumentasi',
        'distribusi_inflasi',
        'produksi_hayati',
        'produksi_mineral',
        'produksi_industri',
        'sosial_dokumentasi',
    ];

    public function index(Request $request): JsonResponse
    {
        $contextsParam = $request->filled('contexts')
            ? array_values(array_filter(array_map('trim', explode(',', (string) $request->string('contexts')))))
            : [];
        $singleContext = count($contextsParam) === 0 && $request->filled('context')
            ? (string) $request->string('context')
            : null;
        $includeAll = $request->boolean('all');

        $fetch = fn (): array => Slide::query()
            ->when(count($contextsParam) > 0, fn ($q) => $q->whereIn('context', $contextsParam))
            ->when($singleContext !== null, fn ($q) => $q->where('context', $singleContext))
            ->when(! $includeAll, fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->toArray();

        if ($includeAll) {
            return response()->json(['data' => $fetch()]);
        }

        $version = (int) Cache::get('slides:version', 1);
        $cacheKey = 'slides:v'.$version.':'.md5(json_encode([$contextsParam, $singleContext]));
        $slides = Cache::remember($cacheKey, 600, $fetch);

        return response()->json(['data' => $slides]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'context' => ['required', Rule::in(self::ALLOWED_CONTEXTS)],
            'title' => ['required', 'string', 'max:200'],
            'caption' => ['nullable', 'string', 'max:500'],
            'image' => ['required_without:image_url', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'image_url' => ['required_without:image', 'nullable', 'url:http,https', 'max:1000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $slide = new Slide(['context' => $data['context']]);
        $this->authorize('create', $slide);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('slides', 'public');
            $data['image_url'] = url(Storage::url($path));
        }

        unset($data['image']);

        $slide->fill($data);
        $slide->save();
        Cache::put('slides:version', ((int) Cache::get('slides:version', 1)) + 1, 86400);

        return response()->json(['data' => $slide], 201);
    }

    public function update(Request $request, Slide $slide): JsonResponse
    {
        $this->authorize('update', $slide);

        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:200'],
            'caption' => ['nullable', 'string', 'max:500'],
            'image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'image_url' => ['sometimes', 'nullable', 'url:http,https', 'max:1000'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($request->hasFile('image')) {
            $oldUrl = $slide->image_url;
            $path = $request->file('image')->store('slides', 'public');
            $data['image_url'] = url(Storage::url($path));
            $this->deleteLocalSlideFile($oldUrl);
        } elseif (array_key_exists('image_url', $data) && empty($data['image_url'])) {
            unset($data['image_url']);
        }

        unset($data['image']);

        $slide->update($data);
        Cache::put('slides:version', ((int) Cache::get('slides:version', 1)) + 1, 86400);

        return response()->json(['data' => $slide]);
    }

    public function destroy(Slide $slide): Response
    {
        $this->authorize('delete', $slide);
        $oldUrl = $slide->image_url;
        $slide->delete();
        Cache::put('slides:version', ((int) Cache::get('slides:version', 1)) + 1, 86400);
        $this->deleteLocalSlideFile($oldUrl);

        return response()->noContent();
    }

    private function deleteLocalSlideFile(?string $imageUrl): void
    {
        if (! $imageUrl) {
            return;
        }
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $urlHost = parse_url($imageUrl, PHP_URL_HOST);
        if ($urlHost && $appHost && strcasecmp($urlHost, $appHost) !== 0) {
            return;
        }
        $parsedPath = parse_url($imageUrl, PHP_URL_PATH);
        if (is_string($parsedPath) && str_starts_with($parsedPath, '/storage/slides/')) {
            $relative = ltrim(substr($parsedPath, strlen('/storage/')), '/');
            if ($relative === '' || str_contains($relative, '..')) {
                return;
            }
            Storage::disk('public')->delete('slides/'.basename($relative));
        }
    }
}
