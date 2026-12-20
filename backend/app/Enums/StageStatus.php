<?php

namespace App\Enums;

enum StageStatus: string
{
    case Pending = 'pending';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Kutilmoqda',
            self::InProgress => 'Jarayonda',
            self::Completed => 'Bajarildi',
            self::Skipped => 'O‘tkazib yuborildi',
        };
    }

    public function isDone(): bool
    {
        return in_array($this, [self::Completed, self::Skipped], true);
    }
}
