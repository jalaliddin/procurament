<?php

namespace App\Enums;

/** Ish va xizmatlarni bajarish usuli («Возможность проведения работ, услуг»). */
enum ExecutionMethod: string
{
    case Own = 'own';
    case Local = 'local';
    case Foreign = 'foreign';

    public function label(): string
    {
        return match ($this) {
            self::Own => 'O‘z kuchi bilan',
            self::Local => 'Mahalliy pudratchilar',
            self::Foreign => 'Xorijiy kompaniyalar',
        };
    }
}
