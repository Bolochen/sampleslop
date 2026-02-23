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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained();
            $table->foreignId('created_by')->constrained('users');

            // What is this payment for?
            // reference_type: 'invoice' (customer paying us) or 'purchase_order' (us paying supplier)
            $table->string('reference_type');
            $table->unsignedBigInteger('reference_id');

            $table->string('payment_number')->unique();
            $table->date('payment_date');
            $table->decimal('amount', 15, 2);
            $table->enum('method', ['cash', 'bank_transfer', 'cheque', 'other'])
                ->default('cash');
            $table->string('reference_number')->nullable()
                ->comment('Bank transfer ref, cheque number, etc');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['reference_type', 'reference_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
