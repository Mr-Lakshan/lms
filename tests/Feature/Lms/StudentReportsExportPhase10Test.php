<?php

namespace Tests\Feature\Lms;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\Organization;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class StudentReportsExportPhase10Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $mine;
    protected Course $theirs;
    protected User $otherTeacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
        $this->setUpOrganization();
        $this->otherTeacher = $this->makeUser('teacher', $this->org);

        $this->mine = $this->makeCourse(['title' => 'My Python']);
        $this->theirs = $this->makeCourse(['title' => 'Their Excel'], null, $this->otherTeacher);

        foreach ([$this->mine, $this->theirs] as $course) {
            $lessons = [$this->makeLesson($course, ['order' => 1]), $this->makeLesson($course, ['order' => 2])];
            $e = Enrollment::create(['user_id' => $this->student->id, 'course_id' => $course->id, 'status' => 'active',
                'enrolled_at' => now()->subDays(30), 'last_accessed_at' => now()->subDay(), 'progress_percentage' => 50]);
            LessonProgress::create(['user_id' => $this->student->id, 'lesson_id' => $lessons[0]->id, 'enrollment_id' => $e->id,
                'started_at' => now()->subDays(3), 'last_viewed_at' => now()->subDays(3), 'completed_at' => now()->subDays(3), 'time_spent_seconds' => 1800]);
        }
    }

    private function quizWithAttempts(Course $course, array $scores): Quiz
    {
        $quiz = Quiz::create(['course_id' => $course->id, 'title' => $course->title . ' quiz', 'passing_score' => 60, 'is_published' => true]);
        foreach ($scores as $i => $pct) {
            QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'attempt_number' => $i + 1,
                'started_at' => now()->subDays(5 - $i), 'completed_at' => now()->subDays(5 - $i), 'status' => 'graded',
                'score' => $pct, 'max_score' => 100, 'percentage' => $pct, 'passed' => $pct >= 60]);
        }

        return $quiz;
    }

    /* ---------- 10.3 Student report ---------- */

    public function test_student_sees_my_progress_report(): void
    {
        $this->quizWithAttempts($this->mine, [40, 80]);
        Certificate::create(['user_id' => $this->student->id, 'course_id' => $this->mine->id, 'organization_id' => $this->org->id,
            'certificate_number' => 'CERT-TEST-1', 'verification_code' => 'abc123', 'issued_at' => now()->subDay(), 'score' => 80,
            'student_name' => $this->student->name, 'course_title' => $this->mine->title, 'organization_name' => $this->org->name]);

        $response = $this->actingAs($this->student)->get(route('student.reports.index'))->assertOk()
            ->assertSee('My Progress')->assertSee('My Python')->assertSee('Their Excel')
            ->assertSee('Quiz performance')->assertSee('Passed')->assertSee('CERT-TEST-1');

        $data = $response->viewData('data');
        $s = $data['summary'];
        $this->assertSame(2, $s['courses']);
        $this->assertSame(3600, $s['seconds']);
        $this->assertSame(2, $s['lessons_done']);
        $this->assertSame(1, $s['quizzes_taken']);
        $this->assertSame(1, $s['quizzes_passed']);
        $this->assertEquals(60, $s['quiz_avg']);       // (40 + 80) / 2
        $this->assertEquals(80, $s['quiz_best_avg']);
        $this->assertSame(1, $s['certificates']);

        $quiz = $data['quizzes']->first();
        $this->assertSame(2, $quiz['attempts']);
        $this->assertEquals(80, $quiz['best']);
        $this->assertEquals(80, $quiz['latest']);
        $this->assertTrue($quiz['passed']);

        $this->assertSame(2, array_sum($data['weekly']['series'][0]['data']));
        $this->assertEquals([30, 30], $data['time_by_course']['series'][0]['data']);
        $this->assertCount(2, $data['score_trend']['labels']);

        // Menu link
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertSee(route('student.reports.index'));
    }

    public function test_empty_student_report(): void
    {
        $new = $this->makeUser('student', $this->org);
        $this->actingAs($new)->get(route('student.reports.index'))->assertOk()
            ->assertSee('enrolled in a course yet')->assertSee('No quizzes taken yet');
    }

    public function test_staff_view_of_student_report_is_scoped(): void
    {
        $this->quizWithAttempts($this->mine, [70]);
        $this->quizWithAttempts($this->theirs, [30]);

        // Teacher sees only their course.
        $data = $this->actingAs($this->teacher)->get(route('admin.reports.student', $this->student))->assertOk()
            ->assertSee('My Python')->assertDontSee('Their Excel')->viewData('data');
        $this->assertSame(1, $data['summary']['courses']);
        $this->assertEquals(70, $data['summary']['quiz_avg']);

        // Admin sees everything.
        $data = $this->actingAs($this->admin)->get(route('admin.reports.student', $this->student))->assertOk()
            ->assertSee('My Python')->assertSee('Their Excel')->viewData('data');
        $this->assertSame(2, $data['summary']['courses']);
        $this->assertEquals(50, $data['summary']['quiz_avg']);
        $this->actingAs($this->admin)->get(route('admin.users.show', $this->student))->assertSee(route('admin.reports.student', $this->student));

        // Teacher with no shared course, staff users, other orgs, students: no access.
        $stranger = $this->makeUser('teacher', $this->org);
        $this->actingAs($stranger)->get(route('admin.reports.student', $this->student))->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.reports.student', $this->teacher))->assertNotFound();
        $foreign = $this->makeUser('student', Organization::create(['name' => 'Elsewhere', 'status' => 'active']));
        $this->actingAs($this->admin)->get(route('admin.reports.student', $foreign))->assertNotFound();
        $this->actingAs($this->student)->get(route('admin.reports.student', $this->student))->assertRedirect();
    }

    /* ---------- 10.4 Export ---------- */

    public function test_student_report_exports_pdf_and_excel(): void
    {
        $this->quizWithAttempts($this->mine, [80]);

        $pdf = $this->actingAs($this->student)->get(route('student.reports.export', ['format' => 'pdf']))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('.pdf', $pdf->headers->get('Content-Disposition'));

        $xlsx = $this->actingAs($this->student)->get(route('student.reports.export', ['format' => 'xlsx']))->assertOk();
        $book = $this->loadWorkbook($xlsx);
        $this->assertSame(['Summary', 'Courses', 'Quiz performance'], $book->getSheetNames());
        $this->assertSame('Course', $book->getSheetByName('Courses')->getCell('A1')->getValue());
        $this->assertSame(80.0, (float) $book->getSheetByName('Quiz performance')->getCell('D2')->getValue());

        // Teacher export of the same student only contains their course.
        $xlsx = $this->actingAs($this->teacher)->get(route('admin.reports.student.export', [$this->student, 'format' => 'xlsx']))->assertOk();
        $courses = $this->loadWorkbook($xlsx)->getSheetByName('Courses');
        $this->assertSame('My Python', $courses->getCell('A2')->getValue());
        $this->assertNull($courses->getCell('A3')->getValue());
    }

    public function test_course_reports_export_every_format(): void
    {
        $this->actingAs($this->teacher);

        foreach (['lessons', 'students'] as $type) {
            $csv = $this->get(route('admin.reports.export', [$this->mine, $type, 'format' => 'csv']))->assertOk();
            $this->assertStringContainsString('text/csv', $csv->headers->get('Content-Type'));

            $pdf = $this->get(route('admin.reports.export', [$this->mine, $type, 'format' => 'pdf']))->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());

            $xlsx = $this->get(route('admin.reports.export', [$this->mine, $type, 'format' => 'xlsx']))->assertOk();
            $this->assertGreaterThanOrEqual(1, $this->loadWorkbook($xlsx)->getSheetCount());
        }

        // Student progress Excel has the full table incl. e-mail.
        $sheet = $this->loadWorkbook($this->get(route('admin.reports.export', [$this->mine, 'students', 'format' => 'xlsx'])))->getSheetByName('Students');
        $this->assertSame('Email', $sheet->getCell('B1')->getValue());
        $this->assertSame($this->student->email, $sheet->getCell('B2')->getValue());

        // Other teacher's course: forbidden in every format.
        $this->get(route('admin.reports.export', [$this->theirs, 'students', 'format' => 'pdf']))->assertForbidden();
    }

    public function test_analytics_exports_every_tab_and_format(): void
    {
        $this->quizWithAttempts($this->mine, [70]);
        $this->actingAs($this->admin);

        foreach (['overview', 'users', 'courses', 'enrollments', 'revenue'] as $tab) {
            $pdf = $this->get(route('admin.analytics.export', ['tab' => $tab, 'format' => 'pdf', 'range' => '12m']))->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());

            $book = $this->loadWorkbook($this->get(route('admin.analytics.export', ['tab' => $tab, 'format' => 'xlsx'])));
            $this->assertSame('Summary', $book->getSheetNames()[0]);
        }

        // CSV is still the default.
        $this->assertStringContainsString('text/csv', $this->get(route('admin.analytics.export', 'overview'))->headers->get('Content-Type'));
        // Unknown format falls back to CSV.
        $this->assertStringContainsString('text/csv', $this->get(route('admin.analytics.export', ['tab' => 'overview', 'format' => 'exe']))->headers->get('Content-Type'));
    }

    public function test_excel_never_stores_formulas(): void
    {
        $this->makeCourse(['title' => '=HYPERLINK("http://evil","x")']);
        $book = $this->loadWorkbook($this->actingAs($this->admin)->get(route('admin.analytics.export', ['tab' => 'courses', 'format' => 'xlsx'])));
        $sheet = $book->getSheetByName('Course performance');

        $found = false;
        foreach ($sheet->getRowIterator(2) as $row) {
            $cell = $sheet->getCell('A' . $row->getRowIndex());
            if (str_starts_with((string) $cell->getValue(), '=HYPERLINK')) {
                $found = true;
                $this->assertSame('s', $cell->getDataType());
            }
        }
        $this->assertTrue($found);
    }

    public function test_export_menus_and_print_are_on_report_pages(): void
    {
        $this->actingAs($this->admin)->get(route('admin.analytics'))->assertSee('Excel (.xlsx)')->assertSee('window.print()', false);
        $this->actingAs($this->teacher)->get(route('admin.reports.course', $this->mine))->assertSee('Excel (.xlsx)')->assertSee('format=pdf', false);
        $this->actingAs($this->student)->get(route('student.reports.index'))->assertSee('format=pdf', false)->assertDontSee('format=csv', false);
    }

    private function loadWorkbook($response)
    {
        $file = $response->baseResponse->getFile()->getPathname();
        $copy = tempnam(sys_get_temp_dir(), 'test') . '.xlsx';
        copy($file, $copy);

        return IOFactory::load($copy);
    }
}
