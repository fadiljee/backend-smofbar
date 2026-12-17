<?php

namespace App\Enums;

enum ActivityTarget: string
{
    case All = 'all';
    case AllTeams = 'all_teams';
    case Team = 'team';
    case User = 'user';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
