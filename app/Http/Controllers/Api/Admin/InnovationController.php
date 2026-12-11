<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Innovation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
            'logo_src' => ['nullable', 'url:http,https', 'max:1000'],
            'icon_key' => ['sometimes', Rule::in(self::ICON_KEYS)],
            'is_flagship' => ['sometimes', 'boolean'],
            'flagship_style' => ['nullable', Rule::in(['dark', 'mint'])],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['string', 'max:120'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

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
            'logo_src' => ['nullable', 'url:http,https', 'max:1000'],
            'icon_key' => ['sometimes', Rule::in(self::ICON_KEYS)],
            'is_flagship' => ['sometimes', 'boolean'],
            'flagship_style' => ['nullable', Rule::in(['dark', 'mint'])],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['string', 'max:120'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $innovation->update($data);

        return response()->json(['data' => $innovation]);
    }

    public function destroy(Innovation $innovation): Response
    {
        $innovation->delete();

        return response()->noContent();
    }
}
