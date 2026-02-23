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
        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users');

            // What triggered this journal?
            // Values: invoice, invoice_cancel, purchase_receipt,
            //         purchase_receipt_cancel, payment, stock_adjustment
            $table->string('reference_type');
            $table->unsignedBigInteger('reference_id');

            $table->string('journal_number')->unique();
            $table->date('date');
            $table->string('description');
            $table->enum('status', ['draft', 'posted'])->default('posted');
            $table->timestamps();

            $table->index(['reference_type', 'reference_id']);
            $table->index(['company_id', 'date']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained();
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->string('description')->nullable();
            $table->timestamps();

            // Validation: a line must have either debit OR credit, not both
            // Enforced in application layer, not DB
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');
    }
};
