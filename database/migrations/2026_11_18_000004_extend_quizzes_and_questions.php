<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Quizzes: can belong to a course directly (final exam) or to a lesson; optional random question pool.
        Schema::table('quizzes', function (Blueprint $table) {
            $table->foreignId('course_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('question_pool_size')->nullable()->after('randomize_options');
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropForeign(['lesson_id']);
        });
        Schema::table('quizzes', function (Blueprint $table) {
            $table->unsignedBigInteger('lesson_id')->nullable()->change();
            $table->foreign('lesson_id')->references('id')->on('lessons')->cascadeOnDelete();
        });

        // Backfill course_id for existing lesson quizzes.
        DB::table('quizzes')->whereNull('course_id')->orderBy('id')->each(function ($quiz) {
            $courseId = DB::table('lessons')
                ->join('chapters', 'chapters.id', '=', 'lessons.chapter_id')
                ->where('lessons.id', $quiz->lesson_id)
                ->value('chapters.course_id');

            if ($courseId) {
                DB::table('quizzes')->where('id', $quiz->id)->update(['course_id' => $courseId]);
            }
        });

        // Questions: essay type, category and difficulty for the question bank.
        Schema::table('questions', function (Blueprint $table) {
            $table->string('type', 30)->default('multiple_choice')->change();
            $table->string('category', 100)->nullable()->after('type');
            $table->string('difficulty', 20)->default('medium')->after('category');
            $table->index(['quiz_id', 'category']);
        });

        // Manual grading audit trail.
        Schema::table('question_responses', function (Blueprint $table) {
            $table->foreignId('graded_by')->nullable()->after('feedback')->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable()->after('graded_by');
        });

        // Attempts: remember which questions were drawn (question pool), and who graded.
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->json('question_ids')->nullable()->after('answers');
            $table->text('feedback')->nullable()->after('question_ids');
            $table->foreignId('graded_by')->nullable()->after('feedback')->constrained('users')->nullOnDelete();
            $table->timestamp('graded_at')->nullable()->after('graded_by');
        });

        // Existing auto-graded responses count as graded already.
        DB::table('question_responses')->whereNotNull('is_correct')->update(['graded_at' => DB::raw('updated_at')]);

        // Before this release, attempts with short answers were marked "graded" even though
        // nobody had graded them. Put those back in the grading queue.
        $ungradedAttemptIds = DB::table('question_responses')
            ->join('questions', 'questions.id', '=', 'question_responses.question_id')
            ->whereIn('questions.type', ['short_answer', 'essay'])
            ->whereNull('question_responses.graded_at')
            ->distinct()
            ->pluck('question_responses.quiz_attempt_id');

        if ($ungradedAttemptIds->isNotEmpty()) {
            DB::table('quiz_attempts')
                ->whereIn('id', $ungradedAttemptIds)
                ->where('status', 'graded')
                ->update(['status' => 'completed', 'passed' => null]);
        }
    }

    public function down(): void
    {
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropForeign(['graded_by']);
            $table->dropColumn(['question_ids', 'feedback', 'graded_by', 'graded_at']);
        });

        Schema::table('question_responses', function (Blueprint $table) {
            $table->dropForeign(['graded_by']);
            $table->dropColumn(['graded_by', 'graded_at']);
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropIndex(['quiz_id', 'category']);
            $table->dropColumn(['category', 'difficulty']);
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropForeign(['course_id']);
            $table->dropColumn(['course_id', 'question_pool_size']);
        });
    }
};
