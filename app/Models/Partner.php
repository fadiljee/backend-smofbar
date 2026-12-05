<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use App\Models\Concerns\OwnedByTeam;
use Illuminate\Database\Eloquent\Model;

class Partner extends Model implements TeamOwned
{
    use OwnedByTeam;

    public static string $ownerTeam = 'lapangan';

    protected $fillable = ['sobat_id', 'name', 'district', 'phone', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
        ];
    }
}
