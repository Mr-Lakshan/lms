<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->longText('instructions')->nullable();

            // Teacher's resource file (brief, template, dataset...)
            $table->string('resource_path')->nullable();
            $table->string('resource_name')->nullable();
            $table->unsignedBigInteger('resource_size')->nullable();

            // text | file | text_file | link
            $table->string('submission_type', 20)->default('file');
            $table->string('allowed_extensions')->nullable();
            $table->unsignedInteger('max_file_kb')->default(10240);
            $table->unsignedTinyInteger('max_files')->default(1);

            $table->unsignedInteger('max_marks')->default(100);
            $table->unsignedInteger('pass_marks')->nullable();

            $table->timestamp('due_at')->nullable();
            $table->boolean('allow_late')->default(true);
            $table->timestamp('late_until')->nullable();
            $table->unsignedTinyInteger('late_penalty_percent')->default(0);
            $table->boolean('allow_resubmission')->default(true);

            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->index(['course_id', 'is_published']);
            $table->index('due_at');
        });

        Schema::create('assignment_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('enrollment_id')->nullable()->constrained()->nullOnDelete();

            // submitted | returned | graded
            $table->string('status', 20)->default('submitted');
            $table->longText('text_answer')->nullable();
            $table->string('link_url', 2048)->nullable();
            $table->json('files')->nullable();
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('is_late')->default(false);

            $table->decimal('marks_awarded', 8, 2)->nullable();
            $table->unsignedTinyInteger('penalty_percent')->default(0);
            $table->decimal('final_marks', 8, 2)->nullable();
            $table->decimal('percentage', 5, 2)->nullable();
            $table->boolean('passed')->nullable();
            $table->text('feedback')->nullable();
            $table->foreignId('graded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();

            $table->unique(['assignment_id', 'user_id']);
            $table->index(['assignment_id', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignment_submissions');
        Schema::dropIfExists('assignments');
    }
};
