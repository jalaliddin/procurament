<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annual_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('title');
            $table->enum('status', ['draft', 'submitted', 'approved', 'returned', 'revision', 'closed'])->default('draft')->index();
            $table->unsignedInteger('version')->default(0)->comment('Oxirgi tasdiqlangan versiya raqami');
            $table->char('currency', 3)->default('UZS');
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->decimal('approved_total_amount', 18, 2)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['department_id', 'year']);
            $table->index(['organization_id', 'year']);
        });

        Schema::create('annual_plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annual_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('line_no')->default(1);
            $table->foreignId('catalog_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->enum('type', ['goods', 'work', 'service'])->default('goods');
            $table->foreignId('category_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->text('specifications')->nullable();
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('total_amount', 18, 2);
            $table->decimal('approved_quantity', 15, 3)->nullable();
            $table->decimal('approved_unit_price', 18, 2)->nullable();
            $table->decimal('approved_amount', 18, 2)->nullable();
            $table->char('currency', 3)->default('UZS');
            $table->text('justification')->nullable();
            $table->unsignedTinyInteger('expected_month')->nullable();
            $table->enum('status', ['new', 'approved', 'modified'])->default('new');
            $table->timestamps();
            $table->index(['annual_plan_id', 'line_no']);
        });
        DB::statement('ALTER TABLE annual_plan_items ADD CONSTRAINT chk_api_quantity CHECK (quantity > 0)');
        DB::statement('ALTER TABLE annual_plan_items ADD CONSTRAINT chk_api_price CHECK (unit_price >= 0)');
        DB::statement('ALTER TABLE annual_plan_items ADD CONSTRAINT chk_api_month CHECK (expected_month IS NULL OR expected_month BETWEEN 1 AND 12)');

        Schema::create('annual_plan_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('annual_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->decimal('total_amount', 18, 2);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['annual_plan_id', 'version']);
        });

        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['annual_plan_items', 'stock_balances']);
            $table->string('target_type');
            $table->unsignedBigInteger('target_id');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('original_name');
            $table->string('file_path');
            $table->enum('status', ['previewed', 'queued', 'processing', 'completed', 'failed', 'cancelled'])->default('previewed')->index();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('skipped_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->json('options')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['target_type', 'target_id']);
        });

        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('data');
            $table->enum('status', ['valid', 'invalid', 'duplicate', 'imported', 'skipped', 'failed'])->default('valid');
            $table->json('errors')->nullable();
            $table->string('message')->nullable();
            $table->index(['import_batch_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['import_rows', 'import_batches', 'annual_plan_versions', 'annual_plan_items', 'annual_plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
