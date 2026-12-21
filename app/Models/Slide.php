<?php

namespace App\Models;

use App\Contracts\TeamOwned;
use Illuminate\Database\Eloquent\Model;

class Slide extends Model implements TeamOwned
{
    protected $fillable = ['context', 'title', 'caption', 'image_url', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
        ];
    }

    public function ownerTeamCode(): string
    {
        return match ($this->context) {
            'potret' => 'humas',
            'struktur_tim' => '__super_admin__',
            'produksi_hayati', 'produksi_mineral', 'produksi_industri' => 'produksi',
            'sosial_dokumentasi' => 'sosial',
            default => 'distribusi',
        };
    }
}
