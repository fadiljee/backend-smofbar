<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLinkRequest;
use App\Http\Requests\UpdateLinkRequest;
use App\Http\Resources\LinkResource;
use App\Models\Link;
use App\Models\Team;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class LinkController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        abort_unless($user->canManageAnything(), 403);

        $query = Link::query()
            ->with('team:id,code,name')
            ->when(! $user->is_super_admin, fn ($q) => $q->whereIn(
                'team_id',
                Team::whereIn('code', $user->adminTeamCodes())->pluck('id')
            ))
            ->when($request->filled('team_id'), fn ($q) => $q->where('team_id', (int) $request->integer('team_id')))
            ->orderBy('team_id')
            ->orderBy('sort_order');

        return LinkResource::collection($query->paginate(50));
    }

    public function store(StoreLinkRequest $request): LinkResource
    {
        $data = $request->validated();

        $link = new Link($data);
        $link->setRelation('team', Team::findOrFail($data['team_id']));
        $this->authorize('create', $link);
        $link->save();

        ActivityLogger::log('link.create', $link);

        return new LinkResource($link);
    }

    public function update(UpdateLinkRequest $request, Link $link): LinkResource
    {
        $link->loadMissing('team');
        $this->authorize('update', $link);

        $data = $request->validated();
        unset($data['team_id']);
        $link->update($data);

        ActivityLogger::log('link.update', $link);

        return new LinkResource($link);
    }

    public function destroy(Link $link): Response
    {
        $link->loadMissing('team');
        $this->authorize('delete', $link);
        ActivityLogger::log('link.delete', $link, ['title' => $link->title, 'team_id' => $link->team_id]);
        $link->delete();

        return response()->noContent();
    }
}
