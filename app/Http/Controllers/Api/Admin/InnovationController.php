<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Innovation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InnovationController extends Controller
{
    private const CATEGORIES = [
        'Layanan & Portal',
        'Monitoring & Survei',
        'Administrasi & Data',
    ];

    private const ICON_KEYS = [
        'smile',
        'globe',
        'layout',
        'compass',
        'file-text',
        'building',
        'smartphone',
        'book-open',
        'activity',
    ];

    public function index(): JsonResponse
    {
        $items = Innovation::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'slug' => ['nullable', 'string', 'max:80', 'alpha_dash', 'unique:innovations,slug'],
            'code' => ['required', 'string', 'max:10'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'description' => ['required', 'string', 'max:2000'],
            'href' => ['required', 'url:http,https', 'max:1000'],
            'internal_page_id' => ['nullable', 'string', 'max:20'],
            'logo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'logo_src' => ['nullable', 'url:http,https', 'max:1000'],
            'icon_key' => ['sometimes', Rule::in(self::ICON_KEYS)],
            'is_flagship' => ['sometimes', 'boolean'],
            'flagship_style' => ['nullable', Rule::in(['dark', 'mint'])],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['string', 'max:120'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('innovations', 'public');
            $data['logo_src'] = url(Storage::url($path));
        }

        unset($data['logo']);

        if (empty($data['slug'])) {
            $base = Str::slug($data['name']) ?: 'inovasi';
            $slug = $base;
            $suffix = 2;
            while (Innovation::where('slug', $slug)->exists()) {
                $slug = "{$base}-{$suffix}";
                $suffix++;
            }
            $data['slug'] = $slug;
        }

        $innovation = Innovation::create($data);

        return response()->json(['data' => $innovation], 201);
    }

    public function update(Request $request, Innovation $innovation): JsonResponse
    {
        $data = $request->validate([
            'slug' => ['sometimes', 'string', 'max:80', 'alpha_dash', Rule::unique('innovations', 'slug')->ignore($innovation->id)],
            'code' => ['sometimes', 'string', 'max:10'],
            'name' => ['sometimes', 'string', 'max:150'],
            'category' => ['sometimes', Rule::in(self::CATEGORIES)],
            'description' => ['sometimes', 'string', 'max:2000'],
            'href' => ['sometimes', 'url:http,https', 'max:1000'],
            'internal_page_id' => ['nullable', 'string', 'max:20'],
            'logo' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'logo_src' => ['nullable', 'url:http,https', 'max:1000'],
            'remove_logo' => ['sometimes', 'boolean'],
            'icon_key' => ['sometimes', Rule::in(self::ICON_KEYS)],
            'is_flagship' => ['sometimes', 'boolean'],
            'flagship_style' => ['nullable', Rule::in(['dark', 'mint'])],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['string', 'max:120'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $oldLogo = $innovation->logo_src;

        if ($request->hasFile('logo')) {
            $path = $request->file('logo')->store('innovations', 'public');
            $data['logo_src'] = url(Storage::url($path));
            $this->deleteLocalLogoFile($oldLogo);
        } elseif ($request->boolean('remove_logo')) {
            $data['logo_src'] = null;
            $this->deleteLocalLogoFile($oldLogo);
        } elseif (array_key_exists('logo_src', $data) && $data['logo_src'] !== $oldLogo) {
            $this->deleteLocalLogoFile($oldLogo);
        }

        unset($data['logo'], $data['remove_logo']);

        $innovation->update($data);

        return response()->json(['data' => $innovation]);
    }

    public function destroy(Innovation $innovation): Response
    {
        $oldLogo = $innovation->logo_src;
        $innovation->delete();
        $this->deleteLocalLogoFile($oldLogo);

        return response()->noContent();
    }

    private function deleteLocalLogoFile(?string $logoUrl): void
    {
        if (! $logoUrl) {
            return;
        }
        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        $urlHost = parse_url($logoUrl, PHP_URL_HOST);
        if ($urlHost && $appHost && strcasecmp($urlHost, $appHost) !== 0) {
            return;
        }
        $parsedPath = parse_url($logoUrl, PHP_URL_PATH);
        if (is_string($parsedPath) && str_starts_with($parsedPath, '/storage/innovations/')) {
            $relative = ltrim(substr($parsedPath, strlen('/storage/')), '/');
            if ($relative === '' || str_contains($relative, '..')) {
                return;
            }
            Storage::disk('public')->delete('innovations/'.basename($relative));
        }
    }
}
