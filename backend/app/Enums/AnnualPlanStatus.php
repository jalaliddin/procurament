<?php

namespace App\Enums;

enum AnnualPlanStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Returned = 'returned';
    case Revision = 'revision';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Qoralama',
            self::Submitted => 'Rahbarga yuborilgan',
            self::Approved => 'Tasdiqlangan',
            self::Returned => 'Qaytarilgan',
            self::Revision => 'Qayta ishlanmoqda',
            self::Closed => 'Yopilgan',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Submitted => 'blue',
            self::Approved => 'green',
            self::Returned => 'orange',
            self::Revision => 'yellow',
            self::Closed => 'dark',
        };
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::Returned, self::Revision], true);
    }
}
