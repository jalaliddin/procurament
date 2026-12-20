<?php

namespace App\Enums;

enum ItemType: string
{
    case Goods = 'goods';
    case Work = 'work';
    case Service = 'service';

    public function label(): string
    {
        return match ($this) {
            self::Goods => 'TMB',
            self::Work => 'Ish',
            self::Service => 'Xizmat',
        };
    }

    public static function fromLabel(string $value): ?self
    {
        $v = mb_strtolower(trim($value));

        return match (true) {
            in_array($v, ['tmb', 'goods', 'tovar', 'товар'], true) => self::Goods,
            in_array($v, ['ish', 'work', 'ishlar', 'работа'], true) => self::Work,
            in_array($v, ['xizmat', 'service', 'xizmatlar', 'услуга'], true) => self::Service,
            default => null,
        };
    }
}
