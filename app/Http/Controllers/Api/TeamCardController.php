<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Link;
use App\Models\Page;
use App\Models\Team;
use App\Models\TeamCard;
use App\Support\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TeamCardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canManageTeamContent(), 403);

        $allowedTeamIds = Team::whereIn('code', $user->adminTeamCodes())->pluck('id');

        $cards = TeamCard::query()
            ->whereIn('team_id', $allowedTeamIds)
            ->when($request->filled('team_id'), fn ($q) => $q->where('team_id', (int) $request->integer('team_id')))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $cards]);
    }

    public function store(Request $request): JsonResponse
    {
        $rejectHomeMatriks = function (string $attribute, mixed $value, \Closure $fail): void {
            if (Str::lower(trim((string) $value)) === 'home_matriks') {
                $fail('Section home_matriks tidak dapat digunakan untuk card tim.');
            }
        };

        $data = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'title' => ['required', 'string', 'max:150'],
            'section' => ['nullable', 'string', 'max:60', 'alpha_dash', $rejectHomeMatriks],
            'description' => ['nullable', 'string', 'max:400'],
            'display_config' => ['nullable', 'array'],
            'display_config.span' => ['nullable', Rule::in(TeamCard::SPAN_OPTIONS)],
            'display_config.variant' => ['nullable', Rule::in(TeamCard::VARIANT_OPTIONS)],
            'display_config.item_style' => ['nullable', Rule::in(TeamCard::ITEM_STYLE_OPTIONS)],
            'display_config.icon' => ['nullable', Rule::in(TeamCard::ICON_OPTIONS)],
            'display_config.icon_tone' => ['nullable', Rule::in(TeamCard::ICON_TONE_OPTIONS)],
            'display_config.kicker' => ['nullable', 'string', 'max:80'],
            'display_config.badge_text' => ['nullable', 'string', 'max:40'],
            'display_config.show_count' => ['nullable', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $team = Team::findOrFail($data['team_id']);
        $card = new TeamCard(['team_id' => $team->id]);
        $card->setRelation('team', $team);
        $this->authorize('create', $card);

        $section = ! empty($data['section'])
            ? Str::lower($data['section'])
            : Str::slug($data['title'], '_');

        $section = Str::limit($section ?: 'card', 55, '');
        if ($section === 'home_matriks') {
            $section = 'card_matriks';
        }

        $base = $section;
        $suffix = 2;
        while (TeamCard::where('team_id', $team->id)->where('section', $section)->exists()) {
            $section = "{$base}_{$suffix}";
            $suffix++;
        }

        $nextOrder = $data['sort_order']
            ?? ((int) TeamCard::where('team_id', $team->id)->max('sort_order') + 1);

        $card->fill([
            'team_id' => $team->id,
            'section' => $section,
            'title' => trim($data['title']),
            'description' => isset($data['description']) && trim($data['description']) !== '' ? trim($data['description']) : null,
            'display_config' => array_key_exists('display_config', $data)
                ? TeamCard::sanitizeDisplayConfig($data['display_config'])
                : null,
            'sort_order' => $nextOrder,
            'is_active' => $data['is_active'] ?? true,
        ]);
        $card->save();

        ActivityLogger::log('team_card.create', $card);

        return response()->json(['data' => $card], 201);
    }

    public function update(Request $request, TeamCard $teamCard): JsonResponse
    {
        $teamCard->loadMissing('team');
        $this->authorize('update', $teamCard);

        $rejectHomeMatriks = function (string $attribute, mixed $value, \Closure $fail): void {
            if (Str::lower(trim((string) $value)) === 'home_matriks') {
                $fail('Section home_matriks tidak dapat digunakan untuk card tim.');
            }
        };

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'section' => [
                'sometimes',
                'string',
                'max:60',
                'alpha_dash',
                $rejectHomeMatriks,
                Rule::unique('team_cards', 'section')
                    ->where('team_id', $teamCard->team_id)
                    ->ignore($teamCard->id),
            ],
            'description' => ['nullable', 'string', 'max:400'],
            'display_config' => ['nullable', 'array'],
            'display_config.span' => ['nullable', Rule::in(TeamCard::SPAN_OPTIONS)],
            'display_config.variant' => ['nullable', Rule::in(TeamCard::VARIANT_OPTIONS)],
            'display_config.item_style' => ['nullable', Rule::in(TeamCard::ITEM_STYLE_OPTIONS)],
            'display_config.icon' => ['nullable', Rule::in(TeamCard::ICON_OPTIONS)],
            'display_config.icon_tone' => ['nullable', Rule::in(TeamCard::ICON_TONE_OPTIONS)],
            'display_config.kicker' => ['nullable', 'string', 'max:80'],
            'display_config.badge_text' => ['nullable', 'string', 'max:40'],
            'display_config.show_count' => ['nullable', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $oldSection = $teamCard->section;
        $newSection = isset($data['section']) ? Str::lower($data['section']) : $oldSection;

        DB::transaction(function () use ($teamCard, $data, $oldSection, $newSection) {
            if (array_key_exists('title', $data)) {
                $teamCard->title = trim($data['title']);
            }
            if (array_key_exists('description', $data)) {
                $desc = $data['description'];
                $teamCard->description = ($desc !== null && trim($desc) !== '') ? trim($desc) : null;
            }
            if (array_key_exists('display_config', $data)) {
                $teamCard->display_config = TeamCard::sanitizeDisplayConfig($data['display_config']);
            }
            if (array_key_exists('sort_order', $data)) {
                $teamCard->sort_order = (int) $data['sort_order'];
            }
            if (array_key_exists('is_active', $data)) {
                $teamCard->is_active = (bool) $data['is_active'];
            }
            $teamCard->section = $newSection;
            $teamCard->save();

            if ($newSection !== $oldSection) {
                Link::query()
                    ->where('team_id', $teamCard->team_id)
                    ->where('section', $oldSection)
                    ->update(['section' => $newSection]);
            }
        });

        $this->flushTeamPageCache($teamCard->team_id);
        ActivityLogger::log('team_card.update', $teamCard, [
            'old_section' => $oldSection,
            'new_section' => $newSection,
        ]);

        return response()->json(['data' => $teamCard->fresh()]);
    }

    public function destroy(TeamCard $teamCard): Response
    {
        $teamCard->loadMissing('team');
        $this->authorize('delete', $teamCard);

        $teamId = $teamCard->team_id;
        $section = $teamCard->section;
        $title = $teamCard->title;

        DB::transaction(function () use ($teamCard, $teamId, $section) {
            Link::query()
                ->where('team_id', $teamId)
                ->where('section', $section)
                ->delete();

            $teamCard->delete();
        });

        $this->flushTeamPageCache($teamId);
        ActivityLogger::log('team_card.delete', $teamCard, [
            'team_id' => $teamId,
            'section' => $section,
            'title' => $title,
        ]);

        return response()->noContent();
    }

    private function flushTeamPageCache(int $teamId): void
    {
        Page::where('team_id', $teamId)
            ->pluck('slug')
            ->each(fn (string $slug) => Cache::forget("page:{$slug}"));
    }
}
