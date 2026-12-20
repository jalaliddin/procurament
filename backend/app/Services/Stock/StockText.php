<?php

namespace App\Services\Stock;

/**
 * Ombor nomlarini (1C eksporti: kirill/lotin aralash) taqqoslash uchun toza matn funksiyalari.
 * Ma’lumotlar bazasiga bog‘liq emas.
 */
final class StockText
{
    /** Kirill harflarining lotin «ko‘rinishdosh»lari (mb_strtolower’dan keyin qo‘llanadi). */
    private const LOOKALIKES = [
        'а' => 'a', 'в' => 'b', 'е' => 'e', 'к' => 'k', 'м' => 'm', 'н' => 'h',
        'о' => 'o', 'р' => 'p', 'с' => 'c', 'т' => 't', 'у' => 'y', 'х' => 'x',
    ];

    private const STOP_WORDS = ['для', 'на', 'по', 'из', 'от', 'до', 'без', 'или'];

    private const NUMBER_WEIGHT = 1.5;

    private const LETTER_WEIGHT = 1.0;

    public static function normalize(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = str_replace('ё', 'е', $s);
        $s = str_replace(['‘', '’', 'ʻ', 'ʼ', "'", '`'], '', $s);

        return strtr($s, self::LOOKALIKES);
    }

    /** @return array<int, string> */
    public static function tokens(string $s): array
    {
        preg_match_all('/\p{L}+|\p{N}+/u', self::normalize($s), $m);
        $stop = array_map(self::normalize(...), self::STOP_WORDS);

        $tokens = [];
        foreach ($m[0] as $token) {
            if (mb_strlen($token, 'UTF-8') < 2 || in_array($token, $stop, true)) {
                continue;
            }
            $tokens[$token] = $token;
        }

        return array_values($tokens);
    }

    public static function score(string $query, string $name, ?string $code = null): float
    {
        $queryTokens = self::tokens($query);
        if ($queryTokens === []) {
            return 0.0;
        }

        if ($code !== null && self::codeMatches($query, $queryTokens, $code)) {
            return 1.0;
        }

        $nameTokens = self::tokens($name);
        if ($nameTokens === []) {
            return 0.0;
        }

        $matched = 0.0;
        foreach ($queryTokens as $token) {
            foreach ($nameTokens as $candidate) {
                if (self::tokensMatch($token, $candidate)) {
                    $matched += self::weight($token);
                    break;
                }
            }
        }

        $denominator = min(self::totalWeight($queryTokens), self::totalWeight($nameTokens));

        return min(1.0, $matched / $denominator);
    }

    /**
     * Katalog kodi tinish belgilari bilan (masalan, 00-00012345) bo‘lishi mumkin: ikki tomondan faqat harf va
     * raqamlar qoldirib solishtiriladi — butun so‘rov, alohida token yoki ketma-ket tokenlar birikmasi bilan.
     *
     * @param  array<int, string>  $queryTokens
     */
    private static function codeMatches(string $query, array $queryTokens, string $code): bool
    {
        $strip = static fn (string $s): string => preg_replace('/[^\p{L}\p{N}]+/u', '', self::normalize($s)) ?? '';
        $needle = $strip($code);
        if ($needle === '') {
            return false;
        }
        if ($strip($query) === $needle) {
            return true;
        }

        $count = count($queryTokens);
        for ($i = 0; $i < $count; $i++) {
            $joined = '';
            for ($j = $i; $j < $count; $j++) {
                $joined .= $queryTokens[$j];
                if ($joined === $needle) {
                    return true;
                }
                if (mb_strlen($joined, 'UTF-8') > mb_strlen($needle, 'UTF-8')) {
                    break;
                }
            }
        }

        return false;
    }

    private static function isNumber(string $token): bool
    {
        return preg_match('/^\p{N}+$/u', $token) === 1;
    }

    private static function weight(string $token): float
    {
        return self::isNumber($token) ? self::NUMBER_WEIGHT : self::LETTER_WEIGHT;
    }

    /** @param array<int, string> $tokens */
    private static function totalWeight(array $tokens): float
    {
        return array_sum(array_map(self::weight(...), $tokens));
    }

    private static function tokensMatch(string $a, string $b): bool
    {
        if (self::isNumber($a) || self::isNumber($b)) {
            return $a === $b;
        }
        if ($a === $b) {
            return true;
        }

        $lenA = mb_strlen($a, 'UTF-8');
        $lenB = mb_strlen($b, 'UTF-8');
        if ($lenA < 4 || $lenB < 4) {
            return false;
        }

        $prefix = 0;
        $max = min($lenA, $lenB);
        while ($prefix < $max && mb_substr($a, $prefix, 1, 'UTF-8') === mb_substr($b, $prefix, 1, 'UTF-8')) {
            $prefix++;
        }

        return $prefix >= min(5, $max);
    }
}
