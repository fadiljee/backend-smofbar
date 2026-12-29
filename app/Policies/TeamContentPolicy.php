<?php

namespace App\Policies;

use App\Contracts\TeamOwned;
use App\Models\EvaluationPeriod;
use App\Models\Link;
use App\Models\News;
use App\Models\NewsArchive;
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
        if ($model instanceof Slide && $user->is_super_admin) {
            return true;
        }

        if ($model instanceof Link && (strtolower((string) $model->section) === 'home_matriks' || strtolower((string) $model->getOriginal('section')) === 'home_matriks')) {
            return (bool) $user->is_super_admin;
        }

        if ($model instanceof EvaluationPeriod && $user->is_super_admin) {
            return true;
        }

        if ($model instanceof News || $model instanceof NewsArchive || $model === News::class || $model === NewsArchive::class) {
            return $user->isAdminOfTeam('nerwilis') || $user->isAdminOfTeam('sosial');
        }

        if ($model instanceof TeamOwned) {
            return $user->isAdminOfTeam($model->ownerTeamCode());
        }

        if ($model === Link::class) {
            return $user->canManageTeamContent();
        }

        if ($model === Slide::class) {
            return $user->is_super_admin || $user->isAdminOfTeam('humas') || $user->isAdminOfTeam('distribusi') || $user->isAdminOfTeam('produksi') || $user->isAdminOfTeam('sosial');
        }

        if (property_exists($model, 'ownerTeam')) {
            return $user->isAdminOfTeam($model::$ownerTeam);
        }

        return false;
    }

    public function update(User $user, TeamOwned $model): bool
    {
        if ($model instanceof Slide && $user->is_super_admin) {
            return true;
        }

        if ($model instanceof Link && (strtolower((string) $model->section) === 'home_matriks' || strtolower((string) $model->getOriginal('section')) === 'home_matriks')) {
            return (bool) $user->is_super_admin;
        }

        if ($model instanceof EvaluationPeriod && $user->is_super_admin) {
            return true;
        }

        if ($model instanceof News || $model instanceof NewsArchive) {
            return $user->isAdminOfTeam('nerwilis') || $user->isAdminOfTeam('sosial');
        }

        return $user->isAdminOfTeam($model->ownerTeamCode());
    }

    public function delete(User $user, TeamOwned $model): bool
    {
        if ($model instanceof Slide && $user->is_super_admin) {
            return true;
        }

        if ($model instanceof Link && (strtolower((string) $model->section) === 'home_matriks' || strtolower((string) $model->getOriginal('section')) === 'home_matriks')) {
            return (bool) $user->is_super_admin;
        }

        if ($model instanceof EvaluationPeriod && $user->is_super_admin) {
            return true;
        }

        if ($model instanceof News || $model instanceof NewsArchive) {
            return $user->isAdminOfTeam('nerwilis') || $user->isAdminOfTeam('sosial');
        }

        return $user->isAdminOfTeam($model->ownerTeamCode());
    }
}
