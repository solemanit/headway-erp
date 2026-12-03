<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no', 30)->unique();
            $table->string('voucher_type', 20)->index();
            $table->date('entry_date')->index();
            $table->foreignId('accounting_period_id')->index()->constrained('accounting_periods');
            $table->string('reference', 100)->nullable();
            $table->text('narration')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->boolean('is_system')->default(false);
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_event', 50)->nullable();
            $table->decimal('total_debit', 15, 2)->default(0);
            $table->decimal('total_credit', 15, 2)->default(0);
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by')->nullable()->index()->constrained('users');
            $table->foreignId('reversal_of_id')->nullable()->index()->constrained('journal_entries');
            $table->foreignId('reversed_by_entry_id')->nullable()->index()->constrained('journal_entries');
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['source_type', 'source_id', 'source_event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
