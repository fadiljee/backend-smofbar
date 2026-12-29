<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLinkRequest;
use App\Http\Requests\UpdateLinkRequest;
use App\Http\Resources\LinkResource;
use App\Models\Link;
use App\Models\Page;
use App\Models\Team;
use App\Support\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LinkController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $section = $request->string('section')->toString();

        // Tautan khusus Beranda (home_matriks) dapat dibaca oleh seluruh pengguna terautentikasi
        if ($section === 'home_matriks') {
            $query = Link::query()
                ->with('team:id,code,name')
                ->where('section', 'home_matriks')
                ->when(! $user->is_super_admin, fn ($q) => $q->where('is_active', true))
                ->orderBy('sort_order')
                ->orderBy('id');

            $perPage = max(1, min((int) $request->integer('per_page', 50), 200));

            return LinkResource::collection($query->paginate($perPage));
        }

        abort_unless($user->canManageTeamContent(), 403);

        $query = Link::query()
            ->with('team:id,code,name')
            ->whereIn(
                'team_id',
                Team::whereIn('code', $user->adminTeamCodes())->pluck('id')
            )
            ->when($request->filled('team_id'), fn ($q) => $q->where('team_id', (int) $request->integer('team_id')))
            ->when($request->filled('section'), fn ($q) => $q->where('section', $section))
            ->orderBy('team_id')
            ->orderBy('sort_order');

        $perPage = max(1, min((int) $request->integer('per_page', 50), 200));

        return LinkResource::collection($query->paginate($perPage));
    }

    public function store(StoreLinkRequest $request): LinkResource
    {
        $data = $request->validated();
        $data['section'] = Str::lower(trim((string) $data['section']));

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
        if (array_key_exists('section', $data)) {
            $data['section'] = Str::lower(trim((string) $data['section']));
            if ($data['section'] === 'home_matriks' && ! $request->user()->is_super_admin) {
                abort(403, 'Section home_matriks khusus Super Admin.');
            }
        }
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

    public function renameSection(Request $request): JsonResponse
    {
        $rejectHomeMatriks = function (string $attribute, mixed $value, \Closure $fail): void {
            if (Str::lower(trim((string) $value)) === 'home_matriks') {
                $fail('Section home_matriks tidak dapat diubah melalui endpoint ini.');
            }
        };

        $data = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'old_section' => ['required', 'string', 'max:60', $rejectHomeMatriks],
            'new_section' => ['required', 'string', 'max:60', 'alpha_dash', $rejectHomeMatriks],
        ]);

        $oldSection = Str::lower(trim($data['old_section']));
        $newSection = Str::lower(trim($data['new_section']));

        $team = Team::findOrFail($data['team_id']);
        $probe = new Link(['team_id' => $team->id]);
        $probe->setRelation('team', $team);
        $this->authorize('update', $probe);

        $updated = Link::query()
            ->where('team_id', $team->id)
            ->where('section', $oldSection)
            ->update(['section' => $newSection]);

        $this->flushTeamPageCache($team->id);
        ActivityLogger::log('link.section.rename', $team, [
            'team_id' => $team->id,
            'old_section' => $oldSection,
            'new_section' => $newSection,
            'affected' => $updated,
        ]);

        return response()->json([
            'section' => $newSection,
            'affected' => $updated,
        ]);
    }

    public function destroySection(Request $request): JsonResponse
    {
        $data = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'section' => [
                'required',
                'string',
                'max:60',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (Str::lower(trim((string) $value)) === 'home_matriks') {
                        $fail('Section home_matriks tidak dapat dihapus melalui endpoint ini.');
                    }
                },
            ],
        ]);

        $section = Str::lower(trim($data['section']));

        $team = Team::findOrFail($data['team_id']);
        $probe = new Link(['team_id' => $team->id]);
        $probe->setRelation('team', $team);
        $this->authorize('delete', $probe);

        $deleted = Link::query()
            ->where('team_id', $team->id)
            ->where('section', $section)
            ->delete();

        $this->flushTeamPageCache($team->id);
        ActivityLogger::log('link.section.delete', $team, [
            'team_id' => $team->id,
            'section' => $section,
            'deleted' => $deleted,
        ]);

        return response()->json(['deleted' => $deleted]);
    }

    private function flushTeamPageCache(int $teamId): void
    {
        Page::where('team_id', $teamId)
            ->pluck('slug')
            ->each(fn (string $slug) => Cache::forget("page:{$slug}"));
    }
}
