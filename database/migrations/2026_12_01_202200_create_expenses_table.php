<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_no', 30)->unique();
            $table->string('title', 200);
            $table->foreignId('expense_category_id')->index()->constrained('expense_categories')->restrictOnDelete();
            $table->date('expense_date')->index();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('payment_method', 20)->nullable();
            $table->string('payment_status', 20)->default('paid')->index();
            $table->date('paid_at')->nullable();
            $table->foreignId('payment_account_id')->nullable()->index()->constrained('accounts');
            $table->string('vendor', 150)->nullable()->index();
            $table->string('reference_no', 100)->nullable();
            $table->text('description')->nullable();
            $table->string('document_path')->nullable();
            $table->string('document_name')->nullable();
            $table->string('document_mime', 150)->nullable();
            $table->foreignId('employee_id')->nullable()->index()->constrained('employees')->nullOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('approved_by')->nullable()->index()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->index()->constrained('users');
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->index()->constrained('journal_entries');
            $table->foreignId('payment_journal_entry_id')->nullable()->index()->constrained('journal_entries');
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
