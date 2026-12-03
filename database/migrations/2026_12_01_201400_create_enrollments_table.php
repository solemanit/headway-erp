<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('enrollment_no', 30)->unique();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('course_id')->index()->constrained('courses')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->index()->constrained('batches')->nullOnDelete();
            $table->foreignId('instructor_id')->nullable()->index()->constrained('employees')->nullOnDelete();
            $table->date('enrollment_date')->index();
            $table->decimal('regular_fee', 15, 2)->default(0);
            $table->string('discount_type', 20)->default('none');
            $table->decimal('discount_value', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->string('discount_category', 30)->nullable();
            $table->foreignId('promotion_id')->nullable()->index()->constrained('promotions')->nullOnDelete();
            $table->string('discount_reason', 500)->nullable();
            $table->string('discount_status', 20)->default('not_required')->index();
            $table->foreignId('discount_approved_by')->nullable()->index()->constrained('users');
            $table->timestamp('discount_approved_at')->nullable();
            $table->decimal('final_fee', 15, 2)->default(0);
            $table->decimal('initial_payment', 15, 2)->default(0);
            $table->string('payment_plan', 20)->default('full');
            $table->unsignedTinyInteger('installment_count')->nullable();
            $table->date('first_due_date')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->foreignId('transferred_from_id')->nullable()->index()->constrained('enrollments');
            $table->foreignId('transferred_to_id')->nullable()->index()->constrained('enrollments');
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->index()->constrained('users');
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'course_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
