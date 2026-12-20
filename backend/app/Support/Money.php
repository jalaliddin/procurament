<?php

namespace App\Support;

/**
 * Pul va miqdor hisob-kitobi — faqat bcmath (string), float ishlatilmaydi.
 */
final class Money
{
    public const AMOUNT_SCALE = 2;

    public const QUANTITY_SCALE = 3;

    public static function normalize(string|int|float|null $value, int $scale = self::AMOUNT_SCALE): string
    {
        if ($value === null || $value === '') {
            return self::zero($scale);
        }
        $value = is_float($value) ? sprintf('%.'.($scale + 2).'F', $value) : trim((string) $value);
        $value = str_replace([' ', ','], ['', '.'], $value);
        if (! is_numeric($value)) {
            throw new \InvalidArgumentException("Noto‘g‘ri son: {$value}");
        }

        return self::round($value, $scale);
    }

    /** Miqdor × narx = summa (2 xona, half-up yaxlitlash). */
    public static function multiply(string $quantity, string $price, int $scale = self::AMOUNT_SCALE): string
    {
        return self::round(bcmul(self::normalize($quantity, 6), self::normalize($price, 6), 8), $scale);
    }

    public static function add(string ...$values): string
    {
        $sum = '0';
        foreach ($values as $v) {
            $sum = bcadd($sum, self::normalize($v, 6), 6);
        }

        return self::round($sum, self::AMOUNT_SCALE);
    }

    public static function addQty(string ...$values): string
    {
        $sum = '0';
        foreach ($values as $v) {
            $sum = bcadd($sum, self::normalize($v, 6), 6);
        }

        return self::round($sum, self::QUANTITY_SCALE);
    }

    public static function sub(string $a, string $b, int $scale = self::AMOUNT_SCALE): string
    {
        return self::round(bcsub(self::normalize($a, 6), self::normalize($b, 6), 6), $scale);
    }

    public static function compare(string $a, string $b, int $scale = 6): int
    {
        return bccomp(self::normalize($a, $scale), self::normalize($b, $scale), $scale);
    }

    public static function isPositive(string $a): bool
    {
        return self::compare($a, '0') > 0;
    }

    public static function isNegative(string $a): bool
    {
        return self::compare($a, '0') < 0;
    }

    public static function min(string $a, string $b): string
    {
        return self::compare($a, $b) <= 0 ? $a : $b;
    }

    public static function max(string $a, string $b): string
    {
        return self::compare($a, $b) >= 0 ? $a : $b;
    }

    public static function zero(int $scale = self::AMOUNT_SCALE): string
    {
        return number_format(0, $scale, '.', '');
    }

    /** Xabarlar uchun: «12.500» → «12.5», «5.000» → «5». */
    public static function trimQty(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    /** Half-up yaxlitlash (manfiy sonlar uchun ham simmetrik). */
    public static function round(string $value, int $scale): string
    {
        $offset = '0.'.str_repeat('0', $scale).'5';
        $result = str_starts_with($value, '-') ? bcsub($value, $offset, $scale) : bcadd($value, $offset, $scale);

        return $result === '-'.self::zero($scale) ? self::zero($scale) : $result;
    }
}
