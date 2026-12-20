<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Initial = 'initial';
    case Receipt = 'receipt';
    case Issue = 'issue';
    case Adjustment = 'adjustment';
    case Reserve = 'reserve';
    case Release = 'release';
    case IssueReserved = 'issue_reserved';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Boshlang‘ich qoldiq',
            self::Receipt => 'Kirim',
            self::Issue => 'Chiqim',
            self::Adjustment => 'Tuzatish',
            self::Reserve => 'Rezerv',
            self::Release => 'Rezerv bekor qilindi',
            self::IssueReserved => 'Rezervdan berildi',
        };
    }
}
