<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches');
            $table->foreignId('enrollment_id')->index()->constrained('enrollments');
            $table->foreignId('student_id')->index()->constrained('students');
            $table->date('attendance_date')->index();
            $table->string('status', 20);
            $table->string('remarks', 255)->nullable();
            $table->foreignId('recorded_by')->nullable()->index()->constrained('users');
            $table->timestamps();

            $table->unique(['batch_id', 'student_id', 'attendance_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_attendances');
    }
};
