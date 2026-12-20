<?php

use App\Support\StandardUnits;
use Illuminate\Database\Migrations\Migration;

/**
 * Standart o‘lchov birliklari (dona, komplekt, metr, kg, tonna, litr …). Excel va 1C importi
 * ularga tayanadi; production’da seeder avtomatik ishlamagani uchun migratsiya orqali qo‘shiladi.
 * Shu kodli yoki shu nomli birlik bor bo‘lsa — qo‘shilmaydi.
 */
return new class extends Migration
{
    public function up(): void
    {
        StandardUnits::ensure();
    }

    public function down(): void
    {
        // Birliklarga katalog va talabnoma bandlari bog‘langan bo‘lishi mumkin — o‘chirilmaydi.
    }
};
