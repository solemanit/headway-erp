<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_code', 30)->unique();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->index()->constrained('departments');
            $table->foreignId('designation_id')->nullable()->index()->constrained('designations');
            $table->string('name', 150);
            $table->string('email')->nullable()->index();
            $table->string('phone', 30)->nullable();
            $table->string('gender', 10)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->text('national_id')->nullable();
            $table->text('address')->nullable();
            $table->string('photo_path')->nullable();
            $table->date('joining_date')->nullable();
            $table->string('employment_type', 20)->default('full_time');
            $table->string('employment_status', 20)->default('active')->index();
            $table->boolean('is_instructor')->default(false)->index();
            $table->string('salary_type', 20)->default('monthly');
            $table->decimal('basic_salary', 15, 2)->default(0);
            $table->string('bank_name', 100)->nullable();
            $table->text('bank_account_no')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
