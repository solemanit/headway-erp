<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 200);
            $table->foreignId('course_category_id')->nullable()->index()->constrained('course_categories')->nullOnDelete();
            $table->longText('description')->nullable();
            $table->unsignedSmallInteger('duration');
            $table->string('duration_unit', 10);
            $table->decimal('regular_fee', 15, 2)->default(0);
            $table->boolean('is_discount_eligible')->default(true);
            $table->string('thumbnail_path')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->foreignId('coordinator_id')->nullable()->index()->constrained('employees')->nullOnDelete();
            $table->foreignId('instructor_id')->nullable()->index()->constrained('employees')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
