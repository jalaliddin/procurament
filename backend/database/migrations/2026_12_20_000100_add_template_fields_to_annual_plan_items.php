<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bo‘limlarning yillik talabnoma shakllaridagi («Годовые МТР заявки», «Годовые заявки по Услугам»)
 * maydonlar: choraklar bo‘yicha taqsimot, obyekt, shartnoma, izoh, bajarish usuli va
 * tizimdan oldin bajarilgan miqdor/summa (limitdan ayriladi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annual_plan_items', function (Blueprint $table) {
            $table->decimal('q1_quantity', 15, 3)->nullable()->after('expected_month');
            $table->decimal('q2_quantity', 15, 3)->nullable()->after('q1_quantity');
            $table->decimal('q3_quantity', 15, 3)->nullable()->after('q2_quantity');
            $table->decimal('q4_quantity', 15, 3)->nullable()->after('q3_quantity');
            $table->string('object_name', 500)->nullable()->after('q4_quantity');
            $table->string('contract_number')->nullable()->after('object_name');
            $table->text('note')->nullable()->after('contract_number');
            $table->string('execution_method', 20)->nullable()->after('note');
            $table->decimal('executed_before_quantity', 15, 3)->default(0)->after('execution_method');
            $table->decimal('executed_before_amount', 18, 2)->default(0)->after('executed_before_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('annual_plan_items', function (Blueprint $table) {
            $table->dropColumn([
                'q1_quantity', 'q2_quantity', 'q3_quantity', 'q4_quantity', 'object_name', 'contract_number',
                'note', 'execution_method', 'executed_before_quantity', 'executed_before_amount',
            ]);
        });
    }
};
