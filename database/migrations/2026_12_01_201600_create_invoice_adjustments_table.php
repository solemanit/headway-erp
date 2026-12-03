<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->index()->constrained('invoices');
            $table->string('type', 20);
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('reason', 500);
            $table->foreignId('journal_entry_id')->nullable()->index()->constrained('journal_entries');
            $table->foreignId('approved_by')->nullable()->index()->constrained('users');
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_adjustments');
    }
};
