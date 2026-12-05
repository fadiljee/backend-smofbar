<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    public function index(): JsonResponse
    {
        $teams = Team::query()
            ->withCount(['users', 'admins'])
            ->orderBy('sort_order')
            ->get(['id', 'code', 'name', 'sort_order']);

        return response()->json(['data' => $teams]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'alpha_dash', 'unique:teams,code'],
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
        ]);

        $team = Team::create($data);

        return response()->json(['data' => $team], 201);
    }

    public function update(Request $request, Team $team): JsonResponse
    {
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:30', 'alpha_dash', Rule::unique('teams', 'code')->ignore($team->id)],
            'name' => ['sometimes', 'string', 'max:100'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:255'],
        ]);

        $team->update($data);

        return response()->json(['data' => $team]);
    }

    public function destroy(Team $team): Response
    {
        $team->delete();

        return response()->noContent();
    }

    /** Daftar Ketua Tim (role=admin) dan Anggota Tim (role=member) pada satu tim kerja. */
    public function members(Team $team): JsonResponse
    {
        $members = $team->users()
            ->with('employee:id,nip,name,position,status,phone')
            ->orderByRaw("CASE WHEN team_user.role = 'admin' THEN 0 ELSE 1 END")
            ->get()
            ->map(fn (User $u) => [
                'user_id' => $u->id,
                'nip' => $u->employee?->nip,
                'name' => $u->employee?->name,
                'email' => $u->email,
                'position' => $u->employee?->position,
                'status' => $u->employee?->status,
                'is_active' => $u->is_active,
                'role' => $u->pivot->role,
                'is_primary' => (bool) $u->pivot->is_primary,
            ]);

        return response()->json([
            'team' => $team->only(['id', 'code', 'name']),
            'data' => $members,
        ]);
    }

    /** Tambah atau ubah peran anggota/ketua tim pada satu tim kerja. */
    public function syncMember(Request $request, Team $team): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['required', Rule::in(['admin', 'member'])],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $team->users()->syncWithoutDetaching([
            $data['user_id'] => [
                'role' => $data['role'],
                'is_primary' => (bool) ($data['is_primary'] ?? false),
            ],
        ]);

        ActivityLogger::log('team.member_sync', $team, [
            'user_id' => $data['user_id'],
            'role' => $data['role'],
        ]);

        return $this->members($team);
    }

    /** Keluarkan anggota/ketua tim dari tim kerja. */
    public function removeMember(Team $team, User $user): Response
    {
        $team->users()->detach($user->id);

        ActivityLogger::log('team.member_remove', $team, ['user_id' => $user->id]);

        return response()->noContent();
    }
}
