<?php

namespace Tests\Feature\MasterData;

use App\Models\Unit;
use App\Support\StandardUnits;
use Tests\TestCase;

class StandardUnitsTest extends TestCase
{
    public function test_migration_adds_standard_units_and_file_spellings_resolve_to_them(): void
    {
        $lookup = StandardUnits::lookup();
        $id = fn (string $code) => Unit::query()->where('code', $code)->value('id');

        foreach (['шт.' => 'PCS', 'Штук' => 'PCS', 'дона' => 'PCS', 'шт (упаковка)' => 'PCS', 'к-т' => 'SET', 'комплект/набор' => 'SET',
            'п/м' => 'MTR', 'пог.м' => 'MTR', 'кг.' => 'KG', 'Тонна' => 'TN', 'тн.' => 'TN', 'литр' => 'L', 'кв.м' => 'M2', 'м3' => 'M3',
            'пара(2 шт)' => 'PAIR', 'Пара' => 'PAIR', 'xizmat' => 'SRV'] as $spelling => $code) {
            $this->assertSame($id($code), $lookup[StandardUnits::key($spelling)] ?? null, $spelling);
        }
        $this->assertArrayNotHasKey(StandardUnits::key('м/к'), $lookup);
    }

    public function test_units_created_by_administrator_are_not_duplicated(): void
    {
        Unit::query()->delete();
        $own = Unit::query()->create(['name' => 'Dona', 'short_name' => 'ta', 'code' => '796']);

        StandardUnits::ensure();
        StandardUnits::ensure();

        $this->assertFalse(Unit::query()->where('code', 'PCS')->exists(), 'Shu nomli birlik bor — standart «dona» qo‘shilmaydi');
        $this->assertSame(1, Unit::query()->where('code', 'KG')->count());
        $this->assertSame($own->id, StandardUnits::lookup()[StandardUnits::key('шт')], 'Fayldagi «шт» administrator yaratgan birlikka bog‘lanadi');
    }
}
