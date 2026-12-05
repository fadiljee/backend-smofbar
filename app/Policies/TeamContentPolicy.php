<?php

namespace App\Policies;

use App\Contracts\TeamOwned;
use App\Models\Link;
use App\Models\Slide;
use App\Models\User;

class TeamContentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, TeamOwned $model): bool
    {
        return true;
    }

    public function create(User $user, TeamOwned|string $model): bool
    {
        if ($model instanceof TeamOwned) {
            return $user->isAdminOfTeam($model->ownerTeamCode());
        }

        if ($user->is_super_admin) {
            return true;
        }

        if ($model === Link::class) {
            return $user->canManageAnything();
        }

        if ($model === Slide::class) {
            return $user->isAdminOfTeam('humas') || $user->isAdminOfTeam('distribusi');
        }

        if (property_exists($model, 'ownerTeam')) {
            return $user->isAdminOfTeam($model::$ownerTeam);
        }

        return false;
    }

    public function update(User $user, TeamOwned $model): bool
    {
        return $user->isAdminOfTeam($model->ownerTeamCode());
    }

    public function delete(User $user, TeamOwned $model): bool
    {
        return $user->isAdminOfTeam($model->ownerTeamCode());
    }
}
