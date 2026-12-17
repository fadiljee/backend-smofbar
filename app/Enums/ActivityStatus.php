<?php

namespace App\Enums;

enum ActivityStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Done = 'done';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Baru',
            self::InProgress => 'Dikerjakan',
            self::Done => 'Selesai',
        };
    }
}
