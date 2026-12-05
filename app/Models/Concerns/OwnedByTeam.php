<?php

namespace App\Models\Concerns;

trait OwnedByTeam
{
    public function ownerTeamCode(): string
    {
        return static::$ownerTeam;
    }
}
