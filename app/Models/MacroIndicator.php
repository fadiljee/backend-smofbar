<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MacroIndicator extends Model
{
    protected $fillable = [
        'code',
        'value',
        'label',
        'note',
        'period',
        'source_url',
        'tone',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
            'sort_order' => 'int',
        ];
    }
}
