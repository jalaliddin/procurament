<?php

namespace App\Support;

use App\Models\Unit;

/**
 * Standart o‘lchov birliklari va ularning Excel/1C fayllarida uchraydigan yozuvlari
 * («шт.», «дона», «к-т», «пог.м» …). Import shu ro‘yxat orqali birlikni topadi.
 */
final class StandardUnits
{
    /** @var array<string, array{name: string, short_name: string, aliases: string[]}> kod => birlik */
    public const UNITS = [
        'PCS' => ['name' => 'dona', 'short_name' => 'dona', 'aliases' => ['шт', 'шт.', 'штук', 'штука', 'штуки', 'дона', 'dona', 'ед', 'ед.', 'pcs']],
        'SET' => ['name' => 'komplekt', 'short_name' => 'kompl.', 'aliases' => ['к-т', 'кт', 'компл', 'компл.', 'комплект', 'комплект/набор', 'компл/набор', 'комплект/набор=1шт', 'набор', 'kompl', 'komplekt']],
        'PACK' => ['name' => 'pachka', 'short_name' => 'pachka', 'aliases' => ['пач', 'пач.', 'пачка', 'упак', 'упак.', 'упаковка']],
        'BOX' => ['name' => 'quti', 'short_name' => 'quti', 'aliases' => ['кор', 'кор.', 'коробка']],
        'MTR' => ['name' => 'metr', 'short_name' => 'm', 'aliases' => ['м', 'м.', 'метр', 'п/м', 'пог.м', 'пог. м', 'п.м', 'п.м.', 'м.п.', 'погонный метр']],
        'KG' => ['name' => 'kilogramm', 'short_name' => 'kg', 'aliases' => ['кг', 'кг.', 'килограмм']],
        'TN' => ['name' => 'tonna', 'short_name' => 't', 'aliases' => ['т', 'т.', 'тн', 'тн.', 'тонна', 'tn']],
        'L' => ['name' => 'litr', 'short_name' => 'l', 'aliases' => ['л', 'л.', 'литр']],
        'M2' => ['name' => 'kvadrat metr', 'short_name' => 'm²', 'aliases' => ['м2', 'м²', 'кв.м', 'кв. м', 'кв.м.', 'm2']],
        'M3' => ['name' => 'kub metr', 'short_name' => 'm³', 'aliases' => ['м3', 'м³', 'куб.м', 'куб. м', 'm3']],
        'KM' => ['name' => 'kilometr', 'short_name' => 'km', 'aliases' => ['км']],
        'PAIR' => ['name' => 'juft', 'short_name' => 'juft', 'aliases' => ['пар', 'пара', 'пары']],
        'SRV' => ['name' => 'xizmat', 'short_name' => 'xizmat', 'aliases' => ['услуга', 'усл.']],
        'MONTH' => ['name' => 'oy', 'short_name' => 'oy', 'aliases' => ['мес', 'мес.', 'месяц']],
        'LIC' => ['name' => 'litsenziya', 'short_name' => 'lits.', 'aliases' => ['лиц.', 'лицензия']],
    ];

    /**
     * Yo‘q standart birliklarni yaratadi. Shu kodli yoki shu nomli birlik bor bo‘lsa
     * (administrator o‘zi qo‘shgan bo‘lishi mumkin) — tegilmaydi.
     */
    public static function ensure(): void
    {
        $existing = Unit::withoutGlobalScopes()->get(['code', 'name', 'short_name']);
        $taken = $existing->flatMap(fn (Unit $u) => [self::key($u->code), self::key($u->name), self::key($u->short_name)])->filter()->flip();

        foreach (self::UNITS as $code => $unit) {
            if (isset($taken[self::key($code)]) || isset($taken[self::key($unit['name'])])) {
                continue;
            }
            Unit::query()->create(['code' => $code, 'name' => $unit['name'], 'short_name' => $unit['short_name'], 'is_active' => true]);
        }
    }

    /**
     * Faol birliklar lug‘ati: kod, qisqa va to‘liq nom hamda standart yozuvlar => unit_id.
     *
     * @return array<string, int>
     */
    public static function lookup(): array
    {
        $map = [];
        $units = Unit::query()->where('is_active', true)->orderBy('id')->get(['id', 'code', 'name', 'short_name']);
        foreach ($units as $unit) {
            foreach ([$unit->code, $unit->short_name, $unit->name] as $alias) {
                if ($alias) {
                    $map[self::key($alias)] ??= $unit->id;
                }
            }
        }
        foreach (self::UNITS as $code => $unit) {
            $id = $map[self::key($code)] ?? $map[self::key($unit['name'])] ?? null;
            if ($id === null) {
                continue;
            }
            foreach ($unit['aliases'] as $alias) {
                $map[self::key($alias)] ??= $id;
            }
        }

        return $map;
    }

    /** «Шт (упаковка)» → «шт», «Пара(2 шт)» → «пара»: qavsdagi izoh va registr e’tiborga olinmaydi. */
    public static function key(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));
        $value = trim(preg_replace('/\(.*?\)/u', '', $value));

        return preg_replace('/\s+/u', ' ', $value);
    }
}
