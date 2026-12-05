<?php

namespace App\Filament\Concerns;

use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;

trait ScopedToAdminTeams
{
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('team');
        $user = auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->is_super_admin) {
            return $query;
        }

        return $query->whereIn(
            'team_id',
            Team::whereIn('code', $user->adminTeamCodes())->pluck('id')
        );
    }
}
