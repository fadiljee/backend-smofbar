<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\Team;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->integer('per_page', 30), 100));

        $users = User::query()
            ->with(['employee:id,nip,name,position,status', 'teams:id,code,name'])
            ->when($request->filled('q'), function ($q) use ($request): void {
                $search = (string) $request->string('q');
                $q->where('email', 'like', "%{$search}%")
                    ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', "%{$search}%")->orWhere('nip', 'like', "%{$search}%"));
            })
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->orderByDesc('id')
            ->paginate($perPage);

        return MeResource::collection($users);
    }

    public function deactivate(User $user, AccountService $accounts): Response
    {
        $accounts->deactivate($user);

        return response()->noContent();
    }

    public function activate(User $user, AccountService $accounts): Response
    {
        $accounts->activate($user);

        return response()->noContent();
    }

    public function unlock(User $user, AccountService $accounts): Response
    {
        $accounts->unlock($user);

        return response()->noContent();
    }

    public function resetPassword(User $user, AccountService $accounts): JsonResponse
    {
        $plain = $accounts->resetPassword($user);

        return response()->json([
            'message' => 'Password berhasil direset. Catat password sementara berikut (hanya ditampilkan sekali).',
            'temporary_password' => $plain,
        ]);
    }

    public function setTeamAdmin(Request $request, User $user, AccountService $accounts): MeResource
    {
        $data = $request->validate([
            'team_id' => ['required', 'integer', 'exists:teams,id'],
            'is_admin' => ['required', 'boolean'],
        ]);

        $team = Team::findOrFail($data['team_id']);
        $accounts->setTeamAdmin($user, $team, (bool) $data['is_admin']);

        return new MeResource($user->fresh()->load('employee', 'teams'));
    }

    public function setSuperAdmin(Request $request, User $user, AccountService $accounts): MeResource
    {
        $data = $request->validate([
            'is_super_admin' => ['required', 'boolean'],
        ]);

        $accounts->setSuperAdmin($user, (bool) $data['is_super_admin']);

        return new MeResource($user->fresh()->load('employee', 'teams'));
    }
}
