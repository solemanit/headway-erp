<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installment_id')->index()->constrained('installments');
            $table->foreignId('student_id')->index()->constrained('students');
            $table->string('type', 20)->index();
            $table->string('channel', 20);
            $table->string('recipient')->nullable();
            $table->string('status', 20)->index();
            $table->text('error')->nullable();
            $table->foreignId('sent_by')->nullable()->index()->constrained('users');
            $table->timestamp('sent_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reminders');
    }
};
