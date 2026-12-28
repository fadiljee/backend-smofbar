<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NewsSource;
use App\Services\NewsFetcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class NewsSourceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis') || $request->user()->isAdminOfTeam('sosial'), 403);

        $sources = NewsSource::query()
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $sources]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis') || $request->user()->isAdminOfTeam('sosial'), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'url' => ['required', 'url:http,https', 'max:1000'],
            'type' => ['sometimes', Rule::in(['rss', 'portal', 'social'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! NewsFetcher::isSafePublicUrl($data['url'])) {
            return response()->json(['message' => 'URL harus mengarah ke alamat publik (bukan localhost/IP privat).'], 422);
        }

        $urlHash = hash('sha256', $data['url']);
        if (NewsSource::where('url_hash', $urlHash)->exists()) {
            return response()->json(['message' => 'URL sumber berita ini sudah terdaftar.'], 422);
        }

        $source = NewsSource::create([
            'name' => $data['name'],
            'url' => $data['url'],
            'url_hash' => $urlHash,
            'type' => $data['type'] ?? $this->guessType($data['url']),
            'is_active' => $data['is_active'] ?? true,
        ]);

        return response()->json(['data' => $source], 201);
    }

    public function update(Request $request, NewsSource $newsSource): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis') || $request->user()->isAdminOfTeam('sosial'), 403);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'url' => ['sometimes', 'url:http,https', 'max:1000'],
            'type' => ['sometimes', Rule::in(['rss', 'portal', 'social'])],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['url'])) {
            if (! NewsFetcher::isSafePublicUrl($data['url'])) {
                return response()->json(['message' => 'URL harus mengarah ke alamat publik (bukan localhost/IP privat).'], 422);
            }

            $urlHash = hash('sha256', $data['url']);
            if (NewsSource::where('url_hash', $urlHash)->where('id', '!=', $newsSource->id)->exists()) {
                return response()->json(['message' => 'URL sumber berita ini sudah terdaftar.'], 422);
            }
            $data['url_hash'] = $urlHash;
        }

        $newsSource->update($data);

        return response()->json(['data' => $newsSource]);
    }

    public function destroy(Request $request, NewsSource $newsSource): Response
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis') || $request->user()->isAdminOfTeam('sosial'), 403);
        $newsSource->delete();

        return response()->noContent();
    }

    public function test(Request $request, NewsSource $newsSource, NewsFetcher $fetcher): JsonResponse
    {
        abort_unless($request->user()->isAdminOfTeam('nerwilis') || $request->user()->isAdminOfTeam('sosial'), 403);

        $result = $fetcher->testSource($newsSource);

        return response()->json([
            'data' => $result,
            'source' => $newsSource->fresh(),
        ]);
    }

    private function guessType(string $url): string
    {
        $lower = strtolower($url);
        if (str_contains($lower, '/rss') || str_contains($lower, '/feed') || str_ends_with($lower, '.xml')) {
            return 'rss';
        }
        foreach (['instagram.com', 'facebook.com', 'fb.com', 'tiktok.com', 'x.com', 'twitter.com', 'youtube.com', 't.me', 'telegram.me'] as $s) {
            if (str_contains($lower, $s)) {
                return 'social';
            }
        }

        return 'portal';
    }
}
