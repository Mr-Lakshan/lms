<?php

namespace Tests\Feature\Lms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Question;
use App\Models\QuestionResponse;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TeacherReportsPhase10Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $course;
    protected Course $other;
    protected array $lessons = [];
    protected Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
        $this->setUpOrganization();

        $this->course = $this->makeCourse(['title' => 'Python Course']);
        for ($i = 1; $i <= 3; $i++) {
            $this->lessons[] = $this->makeLesson($this->course, ['title' => "Lesson $i", 'order' => $i]);
        }
        $this->quiz = Quiz::create(['course_id' => $this->course->id, 'lesson_id' => null, 'title' => 'Final test', 'passing_score' => 60, 'is_published' => true]);

        $otherTeacher = $this->makeUser('teacher', $this->org);
        $this->other = $this->makeCourse(['title' => 'Someone Else Course'], null, $otherTeacher);
    }

    /** Student who completed the first $done lessons. */
    private function student(int $done, array $enrollment = []): User
    {
        $user = $this->makeUser('student', $this->org);
        $e = Enrollment::create(array_merge([
            'user_id' => $user->id, 'course_id' => $this->course->id, 'status' => 'active',
            'enrolled_at' => now()->subDays(20), 'last_accessed_at' => now()->subDay(),
            'progress_percentage' => round($done / 3 * 100, 2),
        ], $enrollment));

        foreach (array_slice($this->lessons, 0, $done) as $lesson) {
            LessonProgress::create(['user_id' => $user->id, 'lesson_id' => $lesson->id, 'enrollment_id' => $e->id,
                'started_at' => now()->subDays(5), 'last_viewed_at' => now()->subDays(5), 'completed_at' => now()->subDays(5), 'time_spent_seconds' => 600]);
        }

        return $user;
    }

    private function attempt(User $user, float $pct, array $answers = []): QuizAttempt
    {
        $attempt = QuizAttempt::create(['quiz_id' => $this->quiz->id, 'user_id' => $user->id, 'attempt_number' => 1,
            'started_at' => now()->subDays(2), 'completed_at' => now()->subDays(2), 'status' => 'graded',
            'score' => $pct, 'max_score' => 100, 'percentage' => $pct, 'passed' => $pct >= 60]);
        foreach ($answers as $questionId => $points) {
            QuestionResponse::create(['quiz_attempt_id' => $attempt->id, 'question_id' => $questionId, 'is_correct' => $points > 0, 'points_earned' => $points]);
        }

        return $attempt;
    }

    public function test_teacher_sees_reports_only_for_own_courses(): void
    {
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertSee(route('admin.reports.course', $this->course));
        $this->actingAs($this->teacher)->get(route('admin.reports.index'))
            ->assertOk()->assertSee('Python Course')->assertDontSee('Someone Else Course');

        foreach (['admin.reports.course', 'admin.reports.students'] as $name) {
            $this->actingAs($this->teacher)->get(route($name, $this->course))->assertOk();
            $this->actingAs($this->teacher)->get(route($name, $this->other))->assertForbidden();
        }
        $this->actingAs($this->teacher)->get(route('admin.reports.export', [$this->other, 'students']))->assertForbidden();

        // Admin sees all; students can't open reports.
        $this->actingAs($this->admin)->get(route('admin.reports.index'))->assertSee('Python Course')->assertSee('Someone Else Course');
        $this->actingAs($this->admin)->get(route('admin.reports.course', $this->other))->assertOk();
        $this->actingAs($this->student)->get(route('admin.reports.index'))->assertRedirect();
    }

    public function test_course_performance_kpis_and_lesson_funnel(): void
    {
        $this->student(3, ['status' => 'completed', 'completed_at' => now()->subDays(3), 'progress_percentage' => 100]);
        $this->student(3);
        $this->student(1);
        $this->student(1);
        $this->student(0, ['status' => 'dropped']); // not counted as a student

        $data = $this->actingAs($this->teacher)->get(route('admin.reports.course', $this->course))
            ->assertOk()->assertSee('Lesson by lesson')->assertSee('Biggest drop')
            ->viewData('data');

        $this->assertSame(4, $data['kpis']['students']);
        $this->assertSame(1, $data['kpis']['dropped']);
        $this->assertEquals(25, $data['kpis']['completion_rate']);
        $this->assertSame(1200, $data['kpis']['avg_time_seconds']); // 8 lessons × 600s / 4 students

        $funnel = $data['lessons'];
        $this->assertSame([4, 2, 2], $funnel->pluck('completed')->all());
        $this->assertEquals([100, 50, 50], $funnel->pluck('completion_rate')->all());
        $this->assertTrue($funnel[1]['biggest_drop']);
        $this->assertEquals(50, $funnel[1]['drop']);
        $this->assertFalse($funnel[2]['biggest_drop']);
    }

    public function test_quiz_results_and_hardest_questions(): void
    {
        $easy = Question::create(['quiz_id' => $this->quiz->id, 'type' => 'multiple_choice', 'question_text' => 'Easy one', 'points' => 1, 'order' => 1, 'options' => ['a', 'b'], 'correct_answers' => [0]]);
        $hard = Question::create(['quiz_id' => $this->quiz->id, 'type' => 'multiple_choice', 'question_text' => 'Tricky generators', 'points' => 2, 'order' => 2, 'options' => ['a', 'b'], 'correct_answers' => [0]]);
        $rare = Question::create(['quiz_id' => $this->quiz->id, 'type' => 'short_answer', 'question_text' => 'Rarely answered', 'points' => 1, 'order' => 3]);

        $s1 = $this->student(3);
        $s2 = $this->student(3);
        $s3 = $this->student(2);
        $this->attempt($s1, 90, [$easy->id => 1, $hard->id => 2, $rare->id => 0]);
        $this->attempt($s2, 40, [$easy->id => 1, $hard->id => 0]);
        $this->attempt($s3, 50, [$easy->id => 1, $hard->id => 0]);
        $this->attempt($s3, 70); // second attempt, passed

        $data = $this->actingAs($this->teacher)->get(route('admin.reports.course', $this->course))
            ->assertSee('Questions students find hardest')->assertSee('Tricky generators')->assertDontSee('Rarely answered')
            ->viewData('data');

        $quiz = $data['quizzes']->first();
        $this->assertSame(3, $quiz['students']);
        $this->assertSame(4, $quiz['attempts']);
        $this->assertEquals(62.5, $quiz['average']);
        $this->assertEquals(50, $quiz['pass_rate']);
        $this->assertSame(2, $quiz['students_passed']);
        $this->assertSame(1, $quiz['students_not_passed']);

        $questions = $data['questions'];
        $this->assertSame('Tricky generators', $questions->first()->question_text);
        $this->assertEquals(33.3, $questions->first()->score);
        $this->assertEquals(100, $questions->firstWhere('id', $easy->id)->score);
        $this->assertNull($questions->firstWhere('id', $rare->id)); // fewer than 3 answers
    }

    public function test_student_progress_report_filters_search_and_sort(): void
    {
        $done = $this->student(3, ['status' => 'completed', 'completed_at' => now()->subDays(3), 'progress_percentage' => 100]);
        $quiet = $this->student(1, ['last_accessed_at' => now()->subDays(10)]);
        $never = $this->student(0, ['last_accessed_at' => null, 'progress_percentage' => 0]);
        $busy = $this->student(2);
        $gone = $this->student(1, ['status' => 'dropped']);
        $this->attempt($busy, 80);
        $busy->update(['name' => 'Zara Busy']);

        $get = fn (array $q = []) => $this->actingAs($this->teacher)->get(route('admin.reports.students', array_merge(['course' => $this->course], $q)))->assertOk()->viewData('data');

        $all = $get();
        $this->assertCount(5, $all['rows']);
        $this->assertSame(['all' => 5, 'active' => 3, 'completed' => 1, 'not_started' => 1, 'inactive' => 2, 'behind' => 2, 'dropped' => 1], $all['counts']);

        $this->assertSame([$quiet->id, $never->id], $get(['filter' => 'inactive'])['rows']->pluck('user_id')->sort()->values()->all());
        $this->assertSame([$never->id], $get(['filter' => 'not_started'])['rows']->pluck('user_id')->all());
        $this->assertSame([$done->id], $get(['filter' => 'completed'])['rows']->pluck('user_id')->all());
        $this->assertSame([$gone->id], $get(['filter' => 'dropped'])['rows']->pluck('user_id')->all());
        $this->assertSame([$busy->id], $get(['q' => 'Zara'])['rows']->pluck('user_id')->all());
        $this->assertSame($done->id, $get(['sort' => 'progress'])['rows']->first()['user_id']);
        $this->assertSame($busy->id, $get(['sort' => 'quiz'])['rows']->first()['user_id']);

        $row = $get(['q' => 'Zara'])['rows']->first();
        $this->assertSame(2, $row['lessons_done']);
        $this->assertSame(3, $row['lessons_total']);
        $this->assertSame(1200, $row['seconds']);
        $this->assertEquals(80, $row['quiz_avg']);
        $this->assertSame(1, $row['quizzes_passed']);

        $this->actingAs($this->teacher)->get(route('admin.reports.students', $this->course))
            ->assertSee('Zara Busy')->assertSee('Inactive 7+ days');
    }

    public function test_csv_exports(): void
    {
        $this->student(2)->update(['name' => '=cmd|evil']);

        $csv = $this->actingAs($this->teacher)->get(route('admin.reports.export', [$this->course, 'students']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Student,Email,Status', $csv);
        $this->assertStringContainsString("'=cmd|evil", $csv);
        $this->assertStringContainsString('2/3', $csv);

        $csv = $this->actingAs($this->teacher)->get(route('admin.reports.export', [$this->course, 'lessons']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Lesson 1', $csv);
        $this->assertStringContainsString('Completion %', $csv);

        $this->actingAs($this->teacher)->get('/admin/reports/courses/' . $this->course->id . '/export/other')->assertNotFound();
    }

    public function test_reports_handle_empty_course_and_admin_analytics_with_graded_quiz(): void
    {
        $empty = $this->makeCourse(['title' => 'Empty Course']);
        $this->actingAs($this->teacher)->get(route('admin.reports.course', $empty))->assertOk()->assertSee('no published lessons');
        $this->actingAs($this->teacher)->get(route('admin.reports.students', $empty))->assertOk()->assertSee('No students match');

        // Regression: per-course quiz averages on the analytics + reports lists.
        $this->attempt($this->student(3), 75);
        $rows = $this->actingAs($this->admin)->get(route('admin.analytics', 'courses'))->assertOk()->viewData('data')['rows'];
        $this->assertEquals(75, $rows->firstWhere('id', $this->course->id)['quiz_score']);
        $this->actingAs($this->teacher)->get(route('admin.reports.index'))->assertOk()->assertSee('75%');
    }
}
