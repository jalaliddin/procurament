<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 performance ko‘rigi:
 * - kechikkan topshiriqlar (status + due_date) — dashboard, deadline buyrug‘i, «kechikkanlar» filtri;
 * - ombor harakatlari davr bo‘yicha (barcha omborlar kesimida hisobot).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_assignments', function (Blueprint $table) {
            $table->index(['status', 'due_date']);
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('procurement_assignments', function (Blueprint $table) {
            $table->dropIndex(['status', 'due_date']);
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
