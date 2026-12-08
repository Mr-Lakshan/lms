<?php

namespace Tests\Feature\Lms;

use App\Models\Enrollment;
use App\Models\QuizAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Loads every page touched in phases 3–5 to make sure the Blade views compile and render.
 */
class PageSmokeTest extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    public function test_all_admin_teacher_and_student_pages_render(): void
    {
        $this->setUpOrganization();
        $this->org->update(['primary_color' => '#224466', 'secondary_color' => '#AA8800']);
        $course = $this->makeCourse();
        $lesson = $this->makeLesson($course, ['content_type' => 'link', 'external_url' => 'https://example.com']);
        $quiz = $this->makeQuiz($course, ['question_pool_size' => 3]);
        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $course->id]);
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'started_at' => now()->subMinutes(5), 'completed_at' => now(), 'status' => 'graded', 'score' => 5, 'max_score' => 10, 'percentage' => 50, 'passed' => false]);

        $adminPages = [
            route('admin.dashboard'),
            route('admin.users.index'),
            route('admin.settings.index'),
            route('admin.courses.index'),
            route('admin.courses.create'),
            route('admin.courses.edit', $course),
            route('admin.courses.content', $course),
            route('admin.courses.students', $course),
            route('admin.lessons.quiz', $quiz->lesson),
            route('admin.lessons.preview', $lesson),
            route('admin.media.index'),
            route('admin.grading.index'),
            route('admin.grading.index', ['status' => 'all', 'quiz' => $quiz->id]),
            route('admin.grading.show', $attempt),
            route('quizzes.result', $attempt),
            route('quizzes.history'),
        ];
        foreach ($adminPages as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }

        foreach ([route('teacher.dashboard'), route('admin.grading.index'), route('admin.grading.show', $attempt)] as $url) {
            $this->actingAs($this->teacher)->get($url)->assertOk();
        }

        foreach ([route('student.dashboard'), route('quizzes.history'), route('quizzes.result', $attempt), route('quizzes.take', ['quizId' => $quiz->id])] as $url) {
            $this->actingAs($this->student)->get($url)->assertOk();
        }

        // Students can't reach admin pages.
        $this->actingAs($this->student)->get(route('admin.grading.index'))->assertRedirect();
        $this->actingAs($this->student)->get(route('admin.media.index'))->assertRedirect();
    }
}
