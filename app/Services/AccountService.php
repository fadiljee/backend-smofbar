<?php

namespace App\Services;

use App\Models\Team;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountService
{
    public function deactivate(User $user): void
    {
        $this->guardLastSuperAdmin($user);

        $user->forceFill(['is_active' => false])->save();
        $user->employee?->update(['is_active' => false]);

        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->tokens()->delete();

        ActivityLogger::log('user.deactivate', $user);
    }

    public function activate(User $user): void
    {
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
        $activeSuperAdmins = User::query()
            ->where('is_super_admin', true)
            ->where('is_active', true)
            ->count();

        if ($user->is_super_admin && $activeSuperAdmins <= 1) {
            abort(422, 'Tidak dapat menonaktifkan atau menurunkan Super Admin terakhir.');
        }
    }
}
