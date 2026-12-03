<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices');
            $table->foreignId('enrollment_id')->index()->constrained('enrollments');
            $table->foreignId('student_id')->index()->constrained('students');
            $table->unsignedSmallInteger('installment_no');
            $table->date('due_date')->index();
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->string('status', 20)->index();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('last_reminder_at')->nullable();
            $table->unsignedInteger('reminder_count')->default(0);
            $table->timestamps();

            $table->unique(['invoice_id', 'installment_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installments');
    }
};
