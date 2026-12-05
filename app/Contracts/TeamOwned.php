<?php

namespace App\Contracts;

interface TeamOwned
{
    public function ownerTeamCode(): string;
}
