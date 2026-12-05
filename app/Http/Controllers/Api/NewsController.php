<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NewsDetailResource;
use App\Http\Resources\NewsResource;
use App\Models\News;
use App\Models\NewsArchive;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class NewsController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->integer('per_page', 9), 30));
        $isMysqlFamily = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        $query = News::query()
            ->select(['id', 'news_category_id', 'title', 'url', 'source', 'region', 'image_url', 'published_at'])
            ->with('category:id,slug,name')
            ->when($request->filled('category'), fn ($q) => $q->whereHas('category', fn ($x) => $x->where('slug', $request->string('category'))))
            ->when($request->filled('q'), function ($q) use ($request, $isMysqlFamily) {
                $search = (string) $request->string('q');

                return $isMysqlFamily
                    ? $q->whereFullText('title', $search)
                    : $q->where('title', 'like', '%'.$search.'%');
            })
            ->orderByDesc('published_at');

        return NewsResource::collection($query->paginate($perPage));
    }

    public function archive(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->integer('per_page', 20), 50));
        $isMysqlFamily = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);

        $rows = NewsArchive::query()
            ->select(['id', 'news_category_id', 'title', 'url', 'source', 'region', 'image_url', 'published_at'])
            ->with('category:id,slug,name')
            ->when($request->filled('year'), fn ($q) => $q->whereYear('published_at', (int) $request->integer('year')))
            ->when($request->filled('q'), function ($q) use ($request, $isMysqlFamily) {
                $search = (string) $request->string('q');

                return $isMysqlFamily
                    ? $q->whereFullText('title', $search)
                    : $q->where('title', 'like', '%'.$search.'%');
            })
            ->orderByDesc('published_at')
            ->simplePaginate($perPage);

        return NewsResource::collection($rows);
    }

    public function show(News $news): NewsDetailResource
    {
        return new NewsDetailResource($news->load('category:id,slug,name'));
    }
}
