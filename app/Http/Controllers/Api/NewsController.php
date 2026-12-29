<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NewsDetailResource;
use App\Http\Resources\NewsResource;
use App\Models\News;
use App\Models\NewsArchive;
use App\Models\NewsCategory;
use App\Services\NewsFetcher;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NewsController extends Controller
{
    private const ARCHIVE_AFTER_DAYS = 7;

    private function excludeCrimeNews(Builder $query): Builder
    {
        foreach (NewsFetcher::crimeKeywords() as $keyword) {
            $query->whereRaw('LOWER(title) NOT LIKE ?', ['%'.$keyword.'%']);
        }

        return $query;
    }

    private function applyCategoryFilter(Builder $query, Request $request): Builder
    {
        if (! $request->filled('category')) {
            return $query;
        }

        $slugs = array_values(array_filter(array_map(
            static fn (string $s): string => trim($s),
            explode(',', (string) $request->string('category'))
        )));

        if ($slugs === []) {
            return $query;
        }

        return count($slugs) > 1
            ? $query->whereHas('category', fn ($x) => $x->whereIn('slug', $slugs))
            : $query->whereHas('category', fn ($x) => $x->where('slug', $slugs[0]));
    }

    private function applyDateFilters(Builder $query, Request $request): Builder
    {
        if ($request->filled('days')) {
            $days = max(1, min((int) $request->integer('days'), 3650));
            $query->where('published_at', '>=', now()->subDays($days));
        }

        if ($request->filled('year')) {
            $query->whereYear('published_at', (int) $request->integer('year'));
        }

        if ($request->filled('date_from')) {
            try {
                $from = Carbon::parse((string) $request->string('date_from'))->startOfDay();
                $query->where('published_at', '>=', $from);
            } catch (\Throwable) {
                // abaikan tanggal tidak valid
            }
        }

        if ($request->filled('date_to')) {
            try {
                $to = Carbon::parse((string) $request->string('date_to'))->endOfDay();
                $query->where('published_at', '<=', $to);
            } catch (\Throwable) {
                // abaikan tanggal tidak valid
            }
        }

        return $query;
    }

    /**
     * Arsipkan otomatis berita yang telah melewati 7 hari ke tabel news_archives.
     * Dibatasi berjalan maksimal 1x per 5 menit via cache agar tidak membebani request.
     */
    private function autoArchiveExpired(): void
    {
        if (! Cache::add('news:auto_archive_7d', true, 300)) {
            return;
        }

        $cutoff = now()->subDays(self::ARCHIVE_AFTER_DAYS);
        $ids = News::query()
            ->where('published_at', '<', $cutoff)
            ->orderBy('id')
            ->limit(500)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($ids): void {
            $placeholders = implode(',', array_fill(0, $ids->count(), '?'));
            $driver = DB::getDriverName();
            $insertKeyword = in_array($driver, ['mysql', 'mariadb'], true)
                ? 'INSERT IGNORE INTO'
                : 'INSERT OR IGNORE INTO';
            $nowSql = in_array($driver, ['mysql', 'mariadb'], true)
                ? 'NOW()'
                : 'CURRENT_TIMESTAMP';

            DB::statement(
                "{$insertKeyword} news_archives
                   (news_category_id, title, url, url_hash, title_hash, source, region,
                    summary, image_url, published_at, fetched_at, created_at, updated_at, archived_at)
                 SELECT news_category_id, title, url, url_hash, title_hash, source, region,
                        summary, image_url, published_at, fetched_at, created_at, updated_at, {$nowSql}
                 FROM news WHERE id IN ({$placeholders})",
                $ids->all()
            );

            News::whereIn('id', $ids)->delete();
        });
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->autoArchiveExpired();

        $perPage = max(1, min((int) $request->integer('per_page', 9), 30));
        $isMysqlFamily = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
        $cutoff = now()->subDays(self::ARCHIVE_AFTER_DAYS);

        $query = News::query()
            ->select(['id', 'news_category_id', 'title', 'url', 'source', 'region', 'image_url', 'published_at'])
            ->with('category:id,slug,name')
            ->where('published_at', '>=', $cutoff)
            ->when($request->filled('region'), fn ($q) => $q->whereRaw('LOWER(region) LIKE ?', ['%'.Str::lower((string) $request->string('region')).'%']))
            ->when($request->filled('q'), function ($q) use ($request, $isMysqlFamily) {
                $search = (string) $request->string('q');

                return $isMysqlFamily
                    ? $q->whereFullText('title', $search)
                    : $q->where('title', 'like', '%'.$search.'%');
            });

        $this->applyCategoryFilter($query, $request);
        $this->applyDateFilters($query, $request);
        $this->excludeCrimeNews($query)->orderByDesc('published_at');

        return NewsResource::collection($query->paginate($perPage));
    }

    public function archive(Request $request): AnonymousResourceCollection
    {
        $this->autoArchiveExpired();

        $perPage = max(1, min((int) $request->integer('per_page', 9), 50));
        $isMysqlFamily = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        $query = NewsArchive::query()
            ->select(['id', 'news_category_id', 'title', 'url', 'source', 'region', 'image_url', 'published_at'])
            ->with('category:id,slug,name')
            ->when($request->filled('region'), fn ($q) => $q->whereRaw('LOWER(region) LIKE ?', ['%'.Str::lower((string) $request->string('region')).'%']))
            ->when($request->filled('q'), function ($q) use ($request, $isMysqlFamily) {
                $search = (string) $request->string('q');

                return $isMysqlFamily
                    ? $q->whereFullText('title', $search)
                    : $q->where('title', 'like', '%'.$search.'%');
            });

        $this->applyCategoryFilter($query, $request);
        $this->applyDateFilters($query, $request);
        $this->excludeCrimeNews($query)->orderByDesc('published_at');

        return NewsResource::collection($query->paginate($perPage));
    }

    public function show(int $news): NewsDetailResource
    {
        $item = News::with('category:id,slug,name')->find($news)
            ?? NewsArchive::with('category:id,slug,name')->findOrFail($news);

        return new NewsDetailResource($item);
    }

    public function showArchive(NewsArchive $newsArchive): NewsDetailResource
    {
        return new NewsDetailResource($newsArchive->load('category:id,slug,name'));
    }

    public function store(Request $request): NewsDetailResource
    {
        $data = $request->validate([
            'news_category_id' => ['nullable', 'integer', 'exists:news_categories,id'],
            'category_slug' => ['nullable', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:300'],
            'url' => ['required', 'url:http,https', 'max:1000'],
            'source' => ['required', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:60'],
            'summary' => ['nullable', 'string'],
            'image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'published_at' => ['required', 'date'],
        ]);

        if (empty($data['news_category_id']) && ! empty($data['category_slug'])) {
            $data['news_category_id'] = NewsCategory::resolveIdBySlug($data['category_slug']);
        }
        unset($data['category_slug']);

        $data['url_hash'] = hash('sha256', $data['url']);
        $data['title_hash'] = hash('sha256', (string) Str::of($data['title'])->lower()->squish());

        if (News::where('url_hash', $data['url_hash'])->exists()) {
            throw ValidationException::withMessages(['url' => ['URL berita sudah terdaftar.']]);
        }

        $news = new News($data);
        $this->authorize('create', $news);
        $news->save();

        return new NewsDetailResource($news->load('category:id,slug,name'));
    }

    public function update(Request $request, News $news): NewsDetailResource
    {
        $this->authorize('update', $news);

        $data = $request->validate([
            'news_category_id' => ['nullable', 'integer', 'exists:news_categories,id'],
            'category_slug' => ['nullable', 'string', 'max:60'],
            'title' => ['sometimes', 'string', 'max:300'],
            'url' => ['sometimes', 'url:http,https', 'max:1000'],
            'source' => ['sometimes', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:60'],
            'summary' => ['nullable', 'string'],
            'image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'published_at' => ['sometimes', 'date'],
        ]);

        if (empty($data['news_category_id']) && ! empty($data['category_slug'])) {
            $data['news_category_id'] = NewsCategory::resolveIdBySlug($data['category_slug']);
        }
        unset($data['category_slug']);

        if (isset($data['url'])) {
            $data['url_hash'] = hash('sha256', $data['url']);
            if (News::where('url_hash', $data['url_hash'])->where('id', '!=', $news->id)->exists()) {
                throw ValidationException::withMessages(['url' => ['URL berita sudah terdaftar.']]);
            }
        }
        if (isset($data['title'])) {
            $data['title_hash'] = hash('sha256', (string) Str::of($data['title'])->lower()->squish());
        }

        $news->update($data);

        return new NewsDetailResource($news->load('category:id,slug,name'));
    }

    public function destroy(News $news): Response
    {
        $this->authorize('delete', $news);
        $news->delete();

        return response()->noContent();
    }

    public function updateArchive(Request $request, NewsArchive $newsArchive): NewsDetailResource
    {
        $this->authorize('update', $newsArchive);

        $data = $request->validate([
            'news_category_id' => ['nullable', 'integer', 'exists:news_categories,id'],
            'category_slug' => ['nullable', 'string', 'max:60'],
            'title' => ['sometimes', 'string', 'max:300'],
            'url' => ['sometimes', 'url:http,https', 'max:1000'],
            'source' => ['sometimes', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:60'],
            'summary' => ['nullable', 'string'],
            'image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'published_at' => ['sometimes', 'date'],
        ]);

        if (empty($data['news_category_id']) && ! empty($data['category_slug'])) {
            $data['news_category_id'] = NewsCategory::resolveIdBySlug($data['category_slug']);
        }
        unset($data['category_slug']);

        if (isset($data['url'])) {
            $data['url_hash'] = hash('sha256', $data['url']);
            if (NewsArchive::where('url_hash', $data['url_hash'])->where('id', '!=', $newsArchive->id)->exists()) {
                throw ValidationException::withMessages(['url' => ['URL berita arsip sudah terdaftar.']]);
            }
        }
        if (isset($data['title'])) {
            $data['title_hash'] = hash('sha256', (string) Str::of($data['title'])->lower()->squish());
        }

        $newsArchive->update($data);

        return new NewsDetailResource($newsArchive->load('category:id,slug,name'));
    }

    public function destroyArchive(NewsArchive $newsArchive): Response
    {
        $this->authorize('delete', $newsArchive);
        $newsArchive->delete();

        return response()->noContent();
    }
}
