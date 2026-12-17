<?php

namespace App\Enums;

enum ActivityPriority: string
{
    case Normal = 'normal';
    case Tinggi = 'tinggi';
    case Mendesak = 'mendesak';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Tinggi => 'Tinggi',
            self::Mendesak => 'Mendesak',
        };
    }
}
