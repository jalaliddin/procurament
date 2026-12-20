<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** 1C «Отчет по складу» hisobotidan ombor qoldiqlarini tenglashtirish importi. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE import_batches MODIFY type ENUM('annual_plan_items', 'stock_balances', 'stock_report_1c') NOT NULL");
    }

    public function down(): void
    {
        DB::table('import_batches')->where('type', 'stock_report_1c')->delete();
        DB::statement("ALTER TABLE import_batches MODIFY type ENUM('annual_plan_items', 'stock_balances') NOT NULL");
    }
};
