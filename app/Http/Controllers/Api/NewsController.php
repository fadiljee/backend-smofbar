<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NewsDetailResource;
use App\Http\Resources\NewsResource;
use App\Models\News;
use App\Models\NewsArchive;
use App\Services\NewsFetcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NewsController extends Controller
{
    private function excludeCrimeNews(Builder $query): Builder
    {
        foreach (NewsFetcher::crimeKeywords() as $keyword) {
            $query->whereRaw('LOWER(title) NOT LIKE ?', ['%'.$keyword.'%']);
        }

        return $query;
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->integer('per_page', 9), 30));
        $isMysqlFamily = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        $query = News::query()
            ->select(['id', 'news_category_id', 'title', 'url', 'source', 'region', 'image_url', 'published_at'])
            ->with('category:id,slug,name')
            ->when($request->filled('category'), fn ($q) => $q->whereHas('category', fn ($x) => $x->where('slug', $request->string('category'))))
            ->when($request->filled('region'), fn ($q) => $q->whereRaw('LOWER(region) LIKE ?', ['%'.Str::lower((string) $request->string('region')).'%']))
            ->when($request->filled('q'), function ($q) use ($request, $isMysqlFamily) {
                $search = (string) $request->string('q');

                return $isMysqlFamily
                    ? $q->whereFullText('title', $search)
                    : $q->where('title', 'like', '%'.$search.'%');
            });

        $this->excludeCrimeNews($query)->orderByDesc('published_at');

        return NewsResource::collection($query->paginate($perPage));
    }

    public function archive(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->integer('per_page', 20), 50));
        $isMysqlFamily = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        $query = NewsArchive::query()
            ->select(['id', 'news_category_id', 'title', 'url', 'source', 'region', 'image_url', 'published_at'])
            ->with('category:id,slug,name')
            ->when($request->filled('year'), fn ($q) => $q->whereYear('published_at', (int) $request->integer('year')))
            ->when($request->filled('region'), fn ($q) => $q->whereRaw('LOWER(region) LIKE ?', ['%'.Str::lower((string) $request->string('region')).'%']))
            ->when($request->filled('q'), function ($q) use ($request, $isMysqlFamily) {
                $search = (string) $request->string('q');

                return $isMysqlFamily
                    ? $q->whereFullText('title', $search)
                    : $q->where('title', 'like', '%'.$search.'%');
            });

        $rows = $this->excludeCrimeNews($query)
            ->orderByDesc('published_at')
            ->simplePaginate($perPage);

        return NewsResource::collection($rows);
    }

    public function show(News $news): NewsDetailResource
    {
        return new NewsDetailResource($news->load('category:id,slug,name'));
    }

    public function store(Request $request): NewsDetailResource
    {
        $data = $request->validate([
            'news_category_id' => ['nullable', 'integer', 'exists:news_categories,id'],
            'title' => ['required', 'string', 'max:300'],
            'url' => ['required', 'url:http,https', 'max:1000'],
            'source' => ['required', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:60'],
            'summary' => ['nullable', 'string'],
            'image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'published_at' => ['required', 'date'],
        ]);

        $data['url_hash'] = hash('sha256', $data['url']);
        $data['title_hash'] = hash('sha256', (string) Str::of($data['title'])->lower()->squish());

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
            'title' => ['sometimes', 'string', 'max:300'],
            'url' => ['sometimes', 'url:http,https', 'max:1000'],
            'source' => ['sometimes', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:60'],
            'summary' => ['nullable', 'string'],
            'image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'published_at' => ['sometimes', 'date'],
        ]);

        if (isset($data['url'])) {
            $data['url_hash'] = hash('sha256', $data['url']);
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
}
