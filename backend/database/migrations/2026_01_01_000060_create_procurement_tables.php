<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('procurement_assignments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('purchase_request_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('ssc_organization_id')->constrained('organizations')->restrictOnDelete();
            $table->enum('status', ['new', 'accepted', 'in_progress', 'completed', 'cancelled'])->default('new');
            $table->string('letter_number', 30)->nullable();
            $table->date('letter_date')->nullable();
            $table->date('due_date')->nullable();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->char('currency', 3)->default('UZS');
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->index(['ssc_organization_id', 'status']);
        });

        Schema::create('procurement_stage_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0)->index();
            $table->unsignedSmallInteger('default_duration_days')->default(3);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('procurement_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('procurement_stage_templates')->nullOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->enum('status', ['pending', 'in_progress', 'completed', 'skipped'])->default('pending');
            $table->date('started_at')->nullable();
            $table->date('planned_end_date')->nullable();
            $table->date('actual_end_date')->nullable();
            $table->foreignId('responsible_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->index(['procurement_assignment_id', 'sort_order']);
            $table->index(['status', 'planned_end_date']);
        });

        Schema::create('procurement_stage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('procurement_stage_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('old_status', 30)->nullable();
            $table->string('new_status', 30)->nullable();
            $table->json('changes')->nullable();
            $table->text('comment')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['procurement_stage_logs', 'procurement_stages', 'procurement_stage_templates', 'procurement_assignments'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
