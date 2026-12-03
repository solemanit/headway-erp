<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_ref', 40)->unique();
            $table->string('receipt_no', 30)->unique();
            $table->foreignId('invoice_id')->index()->constrained('invoices')->restrictOnDelete();
            $table->foreignId('enrollment_id')->index()->constrained('enrollments');
            $table->foreignId('student_id')->index()->constrained('students');
            $table->decimal('amount', 15, 2)->default(0);
            $table->date('payment_date')->index();
            $table->string('payment_method', 20)->index();
            $table->string('method_reference', 100)->nullable();
            $table->foreignId('deposit_account_id')->nullable()->index()->constrained('accounts');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('completed')->index();
            $table->foreignId('received_by')->nullable()->index()->constrained('users');
            $table->foreignId('voided_by')->nullable()->index()->constrained('users');
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->foreignId('journal_entry_id')->nullable()->index()->constrained('journal_entries');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
