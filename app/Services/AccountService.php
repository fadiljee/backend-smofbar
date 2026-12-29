<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Team;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountService
{
    /**
     * Buat akun pegawai (Ketua Tim / Anggota Tim) satuan oleh Super Admin.
     *
     * @return array{user: User, temporary_password: string}
     */
    public function createAccount(array $data): array
    {
        $plain = Str::password(12, symbols: false);

        $user = DB::transaction(function () use ($data, $plain): User {
            $employee = Employee::create([
                'nip' => $data['nip'],
                'nip_bps' => $data['nip_bps'] ?? null,
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'personal_email' => $data['personal_email'] ?? null,
                'position' => $data['position'] ?? null,
                'division' => $data['division'] ?? null,
                'grade' => $data['grade'] ?? null,
                'rank' => $data['rank'] ?? null,
                'status' => $data['status'] ?? 'pns',
                'phone' => $data['phone'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'bank_account_number' => $data['bank_account_number'] ?? null,
                'official_vehicle' => $data['official_vehicle'] ?? null,
                'vehicle_plate' => $data['vehicle_plate'] ?? null,
                'npwp' => $data['npwp'] ?? null,
                'nik' => $data['nik'] ?? null,
                'tmt_bps_babar' => $data['tmt_bps_babar'] ?? null,
                'is_active' => true,
            ]);

            $user = (new User)->forceFill([
                'employee_id' => $employee->id,
                'email' => $data['email'] ?? null,
                'password' => $plain,
                'is_super_admin' => (bool) ($data['is_super_admin'] ?? false),
                'is_head' => (bool) ($data['is_head'] ?? false),
                'is_active' => true,
                'must_change_password' => true,
            ]);
            $user->save();

            if (! empty($data['teams'])) {
                $sync = [];
                foreach ($data['teams'] as $index => $item) {
                    $sync[$item['team_id']] = [
                        'role' => $item['role'] ?? 'member',
                        'is_primary' => (bool) ($item['is_primary'] ?? $index === 0),
                    ];
                }
                $user->teams()->sync($sync);
            }

            return $user;
        });

        ActivityLogger::log('user.create', $user, ['nip' => $data['nip']]);

        return [
            'user' => $user->load('employee', 'teams'),
            'temporary_password' => $plain,
        ];
    }

    public function updateAccount(User $user, array $data): User
    {
        DB::transaction(function () use ($user, $data): void {
            if (array_key_exists('is_super_admin', $data)) {
                $nextSuper = (bool) $data['is_super_admin'];
                if (! $nextSuper && $user->is_super_admin) {
                    $this->guardLastSuperAdmin($user);
                }
                if ((bool) $user->is_super_admin !== $nextSuper) {
                    $user->forceFill(['is_super_admin' => $nextSuper])->save();
                    ActivityLogger::log($nextSuper ? 'super.grant' : 'super.revoke', $user);
                }
            }

            $user->loadMissing('employee');
            $empFields = array_intersect_key($data, array_flip([
                'nip', 'nip_bps', 'name', 'email', 'personal_email', 'position', 'division',
                'grade', 'rank', 'status', 'phone', 'bank_name', 'bank_account_number',
                'official_vehicle', 'vehicle_plate', 'npwp', 'nik', 'tmt_bps_babar',
            ]));
            if ($empFields !== []) {
                $user->employee?->update($empFields);
            }

            if (array_key_exists('email', $data)) {
                $user->update(['email' => $data['email']]);
            }

            if (array_key_exists('is_head', $data)) {
                $user->forceFill(['is_head' => (bool) $data['is_head']])->save();
            }

            if (array_key_exists('teams', $data)) {
                $sync = [];
                foreach ($data['teams'] as $index => $item) {
                    $sync[$item['team_id']] = [
                        'role' => $item['role'] ?? 'member',
                        'is_primary' => (bool) ($item['is_primary'] ?? $index === 0),
                    ];
                }
                $user->teams()->sync($sync);
            }
        });

        ActivityLogger::log('user.update', $user);

        return $user->fresh()->load('employee', 'teams');
    }

    public function deactivate(User $user): void
    {
        $this->guardLastSuperAdmin($user);

        $user->loadMissing('employee');
        $user->forceFill(['is_active' => false])->save();
        $user->employee?->update(['is_active' => false]);

        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->tokens()->delete();

        ActivityLogger::log('user.deactivate', $user);
    }

    public function activate(User $user): void
    {
        $user->loadMissing('employee');
        $user->forceFill([
            'is_active' => true,
            'failed_attempts' => 0,
            'locked_until' => null,
        ])->save();
        $user->employee?->update(['is_active' => true]);

        ActivityLogger::log('user.activate', $user);
    }

    public function unlock(User $user): void
    {
        $user->forceFill([
            'failed_attempts' => 0,
            'locked_until' => null,
        ])->save();

        ActivityLogger::log('user.unlock', $user);
    }

    public function resetPassword(User $user): string
    {
        $plain = Str::password(12, symbols: false);

        $user->forceFill([
            'password' => $plain,
            'must_change_password' => true,
            'failed_attempts' => 0,
            'locked_until' => null,
        ])->save();

        DB::table('sessions')->where('user_id', $user->id)->delete();

        ActivityLogger::log('user.reset_password', $user);

        return $plain;
    }

    public function setTeamAdmin(User $user, Team $team, bool $isAdmin): void
    {
        $user->teams()->syncWithoutDetaching([
            $team->id => ['role' => $isAdmin ? 'admin' : 'member'],
        ]);

        ActivityLogger::log(
            $isAdmin ? 'team.admin_grant' : 'team.admin_revoke',
            $user,
            ['team' => $team->code]
        );
    }

    public function setSuperAdmin(User $user, bool $value): void
    {
        if (! $value) {
            $this->guardLastSuperAdmin($user);
        }

        $user->forceFill(['is_super_admin' => $value])->save();

        ActivityLogger::log($value ? 'super.grant' : 'super.revoke', $user);
    }

    private function guardLastSuperAdmin(User $user): void
    {
        if (! $user->is_super_admin || ! $user->is_active) {
            return;
        }

        $otherActiveSuperAdmins = User::query()
            ->where('is_super_admin', true)
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->count();

        if ($otherActiveSuperAdmins < 1) {
            abort(422, 'Tidak dapat menonaktifkan atau menurunkan Super Admin terakhir.');
        }
    }
}
