<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_statuses', function (Blueprint $table) {
            $table->string('code', 50)->primary();
            $table->string('name');
            $table->string('color', 20)->default('gray');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_final')->default(false);
            $table->timestamps();
        });

        Schema::create('workflow_transitions', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 40);
            $table->string('from_status', 50);
            $table->string('action', 40);
            $table->string('to_status', 50);
            $table->string('permission', 100)->nullable();
            $table->boolean('requires_comment')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('label');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['entity', 'from_status', 'action']);
        });

        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->date('request_date')->index();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('annual_plan_id')->constrained()->restrictOnDelete();
            $table->string('title');
            $table->text('justification');
            $table->date('needed_by')->nullable();
            $table->string('status', 50)->default('draft')->index();
            $table->foreign('status')->references('code')->on('request_statuses')->restrictOnDelete()->cascadeOnUpdate();
            $table->char('currency', 3)->default('UZS');
            $table->decimal('total_amount', 18, 2)->default(0)->comment('Umumiy ehtiyoj summasi');
            $table->decimal('purchase_amount', 18, 2)->default(0)->comment('Xarid qilinadigan qism summasi');
            $table->boolean('exceeds_limit')->default(false);
            $table->text('limit_override_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'department_id']);
        });

        Schema::create('purchase_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('annual_plan_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('specifications')->nullable();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('total_amount', 18, 2);
            $table->decimal('stock_available_quantity', 15, 3)->nullable();
            $table->timestamp('stock_checked_at')->nullable();
            $table->boolean('stock_match_confirmed')->default(false);
            $table->decimal('reserved_quantity', 15, 3)->default(0);
            $table->decimal('purchase_quantity', 15, 3);
            $table->decimal('purchase_amount', 18, 2);
            $table->boolean('exceeds_limit')->default(false);
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->index('annual_plan_item_id');
        });
        DB::statement('ALTER TABLE purchase_request_items ADD CONSTRAINT chk_pri_quantity CHECK (quantity > 0)');
        DB::statement('ALTER TABLE purchase_request_items ADD CONSTRAINT chk_pri_reserved CHECK (reserved_quantity >= 0 AND reserved_quantity <= quantity)');

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_request_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3);
            $table->decimal('issued_quantity', 15, 3)->default(0);
            $table->enum('status', ['active', 'issued', 'released'])->default('active')->index();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->index('purchase_request_item_id');
        });
        DB::statement('ALTER TABLE stock_reservations ADD CONSTRAINT chk_sr_quantity CHECK (quantity > 0 AND issued_quantity >= 0 AND issued_quantity <= quantity)');

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->morphs('approvable');
            $table->string('stage', 40);
            $table->enum('decision', ['approved', 'returned', 'rejected']);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['approvals', 'stock_reservations', 'purchase_request_items', 'purchase_requests', 'workflow_transitions', 'request_statuses'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
