<?php

namespace App\Enums;

enum AssignmentStatus: string
{
    case New = 'new';
    case Accepted = 'accepted';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Yangi',
            self::Accepted => 'Qabul qilingan',
            self::InProgress => 'Jarayonda',
            self::Completed => 'Yakunlangan',
            self::Cancelled => 'Bekor qilingan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'grape',
            self::Accepted => 'blue',
            self::InProgress => 'cyan',
            self::Completed => 'green',
            self::Cancelled => 'gray',
        };
    }
}
