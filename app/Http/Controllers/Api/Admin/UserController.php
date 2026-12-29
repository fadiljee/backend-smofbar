<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\MeResource;
use App\Models\ActivityLog;
use App\Models\Team;
use App\Models\User;
use App\Services\AccountService;
use App\Support\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = max(1, min((int) $request->integer('per_page', 30), 100));

        $users = User::query()
            ->with(['employee', 'teams:id,code,name'])
            ->when($request->filled('q'), function ($q) use ($request): void {
                $search = (string) $request->string('q');
                $q->where(function ($sub) use ($search): void {
                    $sub->where('email', 'like', "%{$search}%")
                        ->orWhereHas('employee', fn ($e) => $e->where('name', 'like', "%{$search}%")->orWhere('nip', 'like', "%{$search}%"));
                });
            })
            ->when($request->has('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->filled('team'), fn ($q) => $q->whereHas('teams', function ($t) use ($request): void {
                $t->where('teams.code', $request->string('team'));
                if ($request->filled('role')) {
                    $t->where('team_user.role', $request->string('role'));
                }
            }))
            ->orderByDesc('id')
            ->paginate($perPage);

        return MeResource::collection($users);
    }

    public function show(User $user): MeResource
    {
        return new MeResource($user->load('employee', 'teams'));
    }

    public function store(Request $request, AccountService $accounts): JsonResponse
    {
        $data = $request->validate([
            'nip' => ['required', 'string', 'regex:/^[0-9A-Za-z\-]{5,30}$/', 'unique:employees,nip'],
            'nip_bps' => ['nullable', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150', 'unique:employees,email', 'unique:users,email'],
            'personal_email' => ['nullable', 'email', 'max:150'],
            'position' => ['nullable', 'string', 'max:120'],
            'division' => ['nullable', 'string', 'max:120'],
            'grade' => ['nullable', 'string', 'max:20'],
            'rank' => ['nullable', 'string', 'max:80'],
            'status' => ['sometimes', Rule::in(['pns', 'pppk', 'ppnpn', 'tenaga_ahli'])],
            'phone' => ['nullable', 'string', 'max:20'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'official_vehicle' => ['nullable', 'string', 'max:120'],
            'vehicle_plate' => ['nullable', 'string', 'max:30'],
            'npwp' => ['nullable', 'string', 'max:40'],
            'nik' => ['nullable', 'string', 'max:30'],
            'tmt_bps_babar' => ['nullable', 'date'],
            'is_super_admin' => ['sometimes', 'boolean'],
            'is_head' => ['sometimes', 'boolean'],
            'teams' => ['sometimes', 'array'],
            'teams.*.team_id' => ['required', 'integer', 'exists:teams,id'],
            'teams.*.role' => ['required', Rule::in(['admin', 'member'])],
            'teams.*.is_primary' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }
        if (isset($data['personal_email'])) {
            $data['personal_email'] = strtolower($data['personal_email']);
        }

        $created = $accounts->createAccount($data);

        return response()->json([
            'data' => new MeResource($created['user']),
            'temporary_password' => $created['temporary_password'],
        ], 201);
    }

    public function update(Request $request, User $user, AccountService $accounts): MeResource
    {
        $data = $request->validate([
            'nip' => ['sometimes', 'string', 'regex:/^[0-9A-Za-z\-]{5,30}$/', Rule::unique('employees', 'nip')->ignore($user->employee_id)],
            'nip_bps' => ['nullable', 'string', 'max:30'],
            'name' => ['sometimes', 'string', 'max:150'],
            'email' => [
                'nullable',
                'email',
                'max:150',
                Rule::unique('employees', 'email')->ignore($user->employee_id),
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'personal_email' => ['nullable', 'email', 'max:150'],
            'position' => ['nullable', 'string', 'max:120'],
            'division' => ['nullable', 'string', 'max:120'],
            'grade' => ['nullable', 'string', 'max:20'],
            'rank' => ['nullable', 'string', 'max:80'],
            'status' => ['sometimes', Rule::in(['pns', 'pppk', 'ppnpn', 'tenaga_ahli'])],
            'phone' => ['nullable', 'string', 'max:20'],
            'bank_name' => ['nullable', 'string', 'max:80'],
            'bank_account_number' => ['nullable', 'string', 'max:50'],
            'official_vehicle' => ['nullable', 'string', 'max:120'],
            'vehicle_plate' => ['nullable', 'string', 'max:30'],
            'npwp' => ['nullable', 'string', 'max:40'],
            'nik' => ['nullable', 'string', 'max:30'],
            'tmt_bps_babar' => ['nullable', 'date'],
            'is_super_admin' => ['sometimes', 'boolean'],
            'is_head' => ['sometimes', 'boolean'],
            'teams' => ['sometimes', 'array'],
            'teams.*.team_id' => ['required', 'integer', 'exists:teams,id'],
            'teams.*.role' => ['required', Rule::in(['admin', 'member'])],
            'teams.*.is_primary' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['email'])) {
            $data['email'] = strtolower($data['email']);
        }
        if (isset($data['personal_email'])) {
            $data['personal_email'] = strtolower($data['personal_email']);
        }

        return new MeResource($accounts->updateAccount($user, $data));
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

    public function destroy(Request $request, User $user): JsonResponse|Response
    {
        $actor = $request->user();

        if ($actor && $actor->id === $user->id) {
            return response()->json([
                'message' => 'Tidak dapat menghapus akun Anda sendiri.',
            ], 422);
        }

        if ($user->is_super_admin && $user->is_active) {
            $otherActiveSuperAdmins = User::query()
                ->where('is_super_admin', true)
                ->where('is_active', true)
                ->where('id', '!=', $user->id)
                ->count();

            if ($otherActiveSuperAdmins === 0) {
                return response()->json([
                    'message' => 'Tidak dapat menghapus satu-satunya Super Admin yang aktif.',
                ], 422);
            }
        }

        $user->load('employee');
        $deletedMeta = [
            'deleted_user_id' => $user->id,
            'nip' => $user->employee?->nip,
            'name' => $user->employee?->name,
            'email' => $user->email,
        ];
        $avatarPath = $user->avatar_path;
        $employee = $user->employee;

        DB::transaction(function () use ($user, $employee): void {
            ActivityLog::query()->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->tokens()->delete();
            $user->teams()->detach();
            $user->forceDelete();

            if ($employee) {
                $stillReferenced = User::withTrashed()
                    ->where('employee_id', $employee->id)
                    ->exists();
                if (! $stillReferenced) {
                    $employee->forceDelete();
                }
            }
        });

        if ($avatarPath && str_starts_with($avatarPath, 'avatars/')) {
            Storage::disk('public')->delete($avatarPath);
        }

        ActivityLogger::log('user.deleted', null, $deletedMeta, $actor?->id);

        return response()->noContent();
    }
}
