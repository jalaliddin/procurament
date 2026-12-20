<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('code', 50)->unique();
            $table->string('address')->nullable();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 15, 3)->default(0);
            $table->decimal('reserved_quantity', 15, 3)->default(0);
            $table->decimal('last_unit_price', 18, 2)->nullable();
            $table->char('currency', 3)->default('UZS');
            $table->timestamps();
            $table->unique(['warehouse_id', 'catalog_item_id']);
            $table->index('catalog_item_id');
        });
        // Oxirgi himoya chizig‘i: qoldiq hech qachon manfiy bo‘lmaydi, rezerv mavjuddan oshmaydi.
        DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT chk_sb_quantity CHECK (quantity >= 0)');
        DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT chk_sb_reserved CHECK (reserved_quantity >= 0 AND reserved_quantity <= quantity)');

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['initial', 'receipt', 'issue', 'adjustment', 'reserve', 'release', 'issue_reserved'])->index();
            $table->decimal('quantity', 15, 3);
            $table->decimal('quantity_change', 15, 3)->default(0);
            $table->decimal('reserved_change', 15, 3)->default(0);
            $table->decimal('balance_after', 15, 3);
            $table->decimal('reserved_after', 15, 3);
            $table->decimal('unit_price', 18, 2)->nullable();
            $table->char('currency', 3)->default('UZS');
            $table->nullableMorphs('reference');
            $table->string('document_number', 100)->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['warehouse_id', 'catalog_item_id', 'created_at']);
        });
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT chk_sm_quantity CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('warehouses');
    }
};
