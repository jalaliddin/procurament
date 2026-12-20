<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_rows', function (Blueprint $table) {
            // Foydalanuvchi tasdig‘idagi qaror: import qilish yoki o‘tkazib yuborish
            $table->enum('decision', ['import', 'skip'])->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('import_rows', fn (Blueprint $table) => $table->dropColumn('decision'));
    }
};
