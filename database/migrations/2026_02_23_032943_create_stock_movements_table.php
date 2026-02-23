<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');

            // Polymorphic-style reference: what caused this movement?
            // Values: invoice, invoice_cancel, purchase_receipt, stock_transfer, adjustment
            $table->string('reference_type');
            $table->unsignedBigInteger('reference_id');

            $table->enum('type', ['in', 'out']);
            $table->decimal('qty', 15, 4);
            $table->decimal('cost_price', 15, 2)->default(0)
                ->comment('Cost per unit at time of movement');
            $table->decimal('qty_before', 15, 4)->comment('Stock before this movement');
            $table->decimal('qty_after', 15, 4)->comment('Stock after this movement');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['reference_type', 'reference_id']);
            $table->index(['product_id', 'warehouse_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
