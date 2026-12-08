<?php

namespace Tests\Feature\Lms;

use App\Livewire\CourseContent;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use App\Services\CourseDuplicator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AssignmentPhase9Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $course;
    protected Lesson $lesson;
    protected Assignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->setUpOrganization();
        $this->course = $this->makeCourse(['title' => 'Essay Writing']);
        $this->makeLesson($this->course, ['title' => 'Read me', 'is_published' => true]);
        $this->lesson = $this->makeLesson($this->course, ['title' => 'Essay 1', 'content_type' => 'assignment', 'is_published' => true]);
        $this->assignment = Assignment::create([
            'course_id' => $this->course->id,
            'lesson_id' => $this->lesson->id,
            'title' => 'Essay 1',
            'instructions' => 'Write 500 words about https://example.com',
            'submission_type' => 'text_file',
            'max_marks' => 50,
            'pass_marks' => 25,
            'due_at' => now()->addDays(3),
            'allow_late' => true,
            'late_penalty_percent' => 10,
            'allow_resubmission' => true,
            'is_published' => true,
            'max_files' => 2,
            'max_file_kb' => 2048,
        ]);
        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'status' => 'active', 'enrolled_at' => now()]);
    }

    private function submitUrl(): string
    {
        return route('student.assignments.submit', [$this->course, $this->lesson]);
    }

    /* ---------- Teacher: create & settings ---------- */

    public function test_new_assignment_lesson_opens_settings_and_creates_draft(): void
    {
        $this->actingAs($this->teacher);

        Livewire::test(CourseContent::class, ['courseId' => $this->course->id])
            ->call('openAddLesson', $this->lesson->chapter_id)
            ->set('lessonTitle', 'Project brief')
            ->set('lessonContentType', 'assignment')
            ->call('saveLesson')
            ->assertRedirect();

        $lesson = Lesson::where('title', 'Project brief')->firstOrFail();
        $this->get(route('admin.lessons.assignment', $lesson))->assertOk()->assertSee('What students hand in');

        $this->assertDatabaseHas('assignments', ['lesson_id' => $lesson->id, 'title' => 'Project brief', 'is_published' => false]);
    }

    public function test_teacher_saves_settings_with_resource_file(): void
    {
        $this->actingAs($this->teacher)->put(route('admin.lessons.assignment.update', $this->lesson), [
            'title' => 'Essay 1 (final)',
            'instructions' => 'New instructions',
            'submission_type' => 'file',
            'allowed_extensions' => 'pdf, .DOCX, php',
            'max_file_mb' => 5,
            'max_files' => 3,
            'max_marks' => 40,
            'pass_marks' => 20,
            'due_at' => now()->addWeek()->format('Y-m-d\TH:i'),
            'allow_late' => 0,
            'allow_resubmission' => 0,
            'is_published' => 1,
            'resource' => UploadedFile::fake()->create('brief.pdf', 100, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $a = $this->assignment->fresh();
        $this->assertSame('Essay 1 (final)', $a->title);
        $this->assertSame('Essay 1 (final)', $this->lesson->fresh()->title);
        $this->assertSame('pdf,docx', $a->allowed_extensions); // php stripped
        $this->assertSame(5120, $a->max_file_kb);
        $this->assertFalse($a->allow_late);
        $this->assertSame(0, $a->late_penalty_percent);
        Storage::disk('local')->assertExists($a->resource_path);

        // Students in the course can download the brief.
        $this->actingAs($this->student)->get(route('assignments.resource', $a))->assertOk();
    }

    public function test_settings_validation(): void
    {
        $this->actingAs($this->teacher)->put(route('admin.lessons.assignment.update', $this->lesson), [
            'title' => 'Essay', 'submission_type' => 'file', 'max_marks' => 10, 'pass_marks' => 20,
        ])->assertSessionHasErrors('pass_marks');

        $this->actingAs($this->teacher)->put(route('admin.lessons.assignment.update', $this->lesson), [
            'title' => 'Essay', 'submission_type' => 'file', 'max_marks' => 10, 'allow_late' => 1,
            'due_at' => '2026-12-10T10:00', 'late_until' => '2026-12-01T10:00',
        ])->assertSessionHasErrors('late_until');
    }

    public function test_other_teachers_and_students_cannot_manage_assignment(): void
    {
        $other = $this->makeUser('teacher', $this->org);
        $this->actingAs($other)->get(route('admin.lessons.assignment', $this->lesson))->assertForbidden();
        $this->actingAs($other)->put(route('admin.lessons.assignment.update', $this->lesson), ['title' => 'x'])->assertForbidden();
        $this->actingAs($this->student)->get(route('admin.lessons.assignment', $this->lesson))->assertRedirect();

        $sub = AssignmentSubmission::create(['assignment_id' => $this->assignment->id, 'user_id' => $this->student->id, 'status' => 'submitted', 'submitted_at' => now(), 'text_answer' => 'hi']);
        $this->actingAs($other)->get(route('admin.assignments.submissions.show', $sub))->assertForbidden();
        $this->actingAs($other)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'grade', 'marks' => 50])->assertForbidden();
        $this->actingAs($other)->get(route('admin.assignments.index'))->assertOk()->assertDontSee($this->student->name);
    }

    /* ---------- Student submission ---------- */

    public function test_student_sees_assignment_and_submits_text_and_file(): void
    {
        $this->actingAs($this->student)->get(route('student.courses.lesson', [$this->course, $this->lesson]))
            ->assertOk()
            ->assertSee('Write 500 words')
            ->assertSee('Submit assignment')
            ->assertDontSee('Mark complete');

        $this->actingAs($this->student)->post($this->submitUrl(), [
            'text_answer' => 'My essay text',
            'files' => [UploadedFile::fake()->create('essay.pdf', 200, 'application/pdf')],
        ])->assertRedirect()->assertSessionHas('success');

        $sub = AssignmentSubmission::firstOrFail();
        $this->assertSame('submitted', $sub->status);
        $this->assertFalse($sub->is_late);
        $this->assertCount(1, $sub->files);
        Storage::disk('local')->assertExists($sub->files[0]['path']);

        // Own file downloads; other students can't.
        $this->actingAs($this->student)->get(route('assignments.submissions.file', [$sub, 0]))->assertOk();
        $this->actingAs($this->makeUser('student', $this->org))->get(route('assignments.submissions.file', [$sub, 0]))->assertNotFound();
        $this->actingAs($this->teacher)->get(route('assignments.submissions.file', [$sub, 0]))->assertOk();

        // Still not complete: waiting for grading.
        $this->assertSame(0, \App\Models\LessonProgress::where('lesson_id', $this->lesson->id)->whereNotNull('completed_at')->count());
        $this->actingAs($this->student)->post(route('student.courses.lesson.complete', [$this->course, $this->lesson]))->assertSessionHas('error');
    }

    public function test_submission_rules_for_types_and_files(): void
    {
        $this->actingAs($this->student);

        // Nothing handed in
        $this->post($this->submitUrl(), [])->assertSessionHasErrors('submission');

        // Wrong extension
        $this->post($this->submitUrl(), ['files' => [UploadedFile::fake()->create('virus.exe', 10)]])->assertSessionHasErrors('files.0');

        // Too big (2 MB limit)
        $this->post($this->submitUrl(), ['files' => [UploadedFile::fake()->create('big.pdf', 3000, 'application/pdf')]])->assertSessionHasErrors('files.0');

        // Too many files
        $files = [UploadedFile::fake()->create('a.pdf', 1), UploadedFile::fake()->create('b.pdf', 1), UploadedFile::fake()->create('c.pdf', 1)];
        $this->post($this->submitUrl(), ['files' => $files])->assertSessionHasErrors('files');

        // Link-only assignment needs a valid URL
        $this->assignment->update(['submission_type' => 'link']);
        $this->post($this->submitUrl(), ['link_url' => 'not a url'])->assertSessionHasErrors('link_url');
        $this->post($this->submitUrl(), ['link_url' => 'https://docs.google.com/document/d/abc'])->assertSessionHasNoErrors();
        $this->assertSame('https://docs.google.com/document/d/abc', AssignmentSubmission::first()->link_url);

        $this->assertSame(1, AssignmentSubmission::count());
    }

    public function test_resubmission_replaces_files_and_can_be_turned_off(): void
    {
        $this->actingAs($this->student)->post($this->submitUrl(), ['files' => [UploadedFile::fake()->create('v1.pdf', 10)]]);
        $old = AssignmentSubmission::first()->files[0]['path'];

        $this->actingAs($this->student)->post($this->submitUrl(), [
            'remove_files' => [0],
            'files' => [UploadedFile::fake()->create('v2.pdf', 10)],
        ])->assertSessionHas('success');

        $sub = AssignmentSubmission::first();
        $this->assertSame(2, $sub->attempt);
        $this->assertSame('v2.pdf', $sub->files[0]['name']);
        Storage::disk('local')->assertMissing($old);

        $this->assignment->update(['allow_resubmission' => false]);
        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'again'])->assertSessionHasErrors('submission');
    }

    public function test_late_submission_handling(): void
    {
        $this->travelTo(now()->addDays(4)); // past due

        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'Sorry, late'])->assertSessionHas('success');
        $sub = AssignmentSubmission::first();
        $this->assertTrue($sub->is_late);

        // Penalty: 10% of 40 = 36
        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'grade', 'marks' => 40, 'feedback' => 'Good'])->assertRedirect();
        $sub->refresh();
        $this->assertEquals(36, (float) $sub->final_marks);
        $this->assertSame(10, $sub->penalty_percent);

        // Waived
        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'grade', 'marks' => 40, 'waive_penalty' => 1]);
        $this->assertEquals(40, (float) $sub->fresh()->final_marks);
    }

    public function test_closed_when_late_not_allowed_or_window_over(): void
    {
        $other = $this->makeUser('student', $this->org);
        Enrollment::create(['user_id' => $other->id, 'course_id' => $this->course->id, 'status' => 'active', 'enrolled_at' => now()]);

        $this->assignment->update(['allow_late' => true, 'late_until' => now()->addDays(5)]);
        $this->travelTo(now()->addDays(6));
        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'Too late'])->assertSessionHasErrors('submission');

        $this->assignment->update(['allow_late' => false, 'late_until' => null]);
        $this->actingAs($other)->post($this->submitUrl(), ['text_answer' => 'Too late'])->assertSessionHasErrors('submission');
        $this->actingAs($other)->get(route('student.courses.lesson', [$this->course, $this->lesson]))->assertSee('deadline for this assignment has passed');

        $this->assertSame(0, AssignmentSubmission::count());
    }

    public function test_non_enrolled_and_draft_assignments_cannot_be_submitted(): void
    {
        $outsider = $this->makeUser('student', $this->org);
        $this->actingAs($outsider)->post($this->submitUrl(), ['text_answer' => 'x'])->assertRedirect(route('student.courses.show', $this->course));

        $this->assignment->update(['is_published' => false]);
        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'x'])->assertNotFound();
        $this->actingAs($this->student)->get(route('student.courses.lesson', [$this->course, $this->lesson]))
            ->assertOk()->assertSee('been set up yet')->assertDontSee('Write 500 words');

        $this->assertSame(0, AssignmentSubmission::count());
    }

    /* ---------- Grading & progress ---------- */

    public function test_grading_pass_completes_lesson_and_course(): void
    {
        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'My work']);
        // Finish the other lesson.
        $first = Lesson::where('title', 'Read me')->first();
        $this->actingAs($this->student)->post(route('student.courses.lesson.complete', [$this->course, $first]));

        $enrollment = Enrollment::first();
        $this->assertEquals(50, (float) $enrollment->fresh()->progress_percentage);

        $sub = AssignmentSubmission::first();

        // Below pass mark → not complete
        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'grade', 'marks' => 10, 'feedback' => 'Needs work']);
        $this->assertFalse($sub->fresh()->passed);
        $this->assertEquals(50, (float) $enrollment->fresh()->progress_percentage);

        // Regrade to pass → lesson and course complete, certificate issued
        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'grade', 'marks' => 30, 'feedback' => 'Well done']);
        $this->assertTrue($sub->fresh()->passed);
        $this->assertSame('completed', $enrollment->fresh()->status);
        $this->assertDatabaseHas('certificates', ['user_id' => $this->student->id, 'course_id' => $this->course->id]);

        // Student sees grade + feedback, can't resubmit any more
        $this->actingAs($this->student)->get(route('student.courses.lesson', [$this->course, $this->lesson]))
            ->assertSee('30 / 50')->assertSee('Well done')->assertDontSee('Resubmit');
        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'change'])->assertSessionHasErrors('submission');
    }

    public function test_return_for_changes_allows_resubmission_after_deadline(): void
    {
        $this->assignment->update(['allow_resubmission' => false, 'allow_late' => false]);
        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'Draft']);
        $sub = AssignmentSubmission::first();

        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'return'])
            ->assertSessionHasErrors('feedback');

        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'return', 'feedback' => 'Add a conclusion'])
            ->assertSessionHasNoErrors();
        $this->assertSame('returned', $sub->fresh()->status);

        $this->travelTo(now()->addDays(10)); // well past due, late not allowed
        $this->actingAs($this->student)->get(route('student.assignments.index'))->assertSee('Returned for changes');
        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'Draft + conclusion'])->assertSessionHas('success');

        $sub->refresh();
        $this->assertSame('submitted', $sub->status);
        $this->assertSame(2, $sub->attempt);
        $this->assertTrue($sub->is_late);
    }

    public function test_grading_pages_and_counts(): void
    {
        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'My essay']);
        $sub = AssignmentSubmission::first();

        $this->assertSame(1, $this->teacher->pendingGradingCount());

        $this->actingAs($this->teacher)->get(route('admin.assignments.index'))->assertOk()->assertSee($this->student->name)->assertSee('Essay 1');
        $this->actingAs($this->teacher)->get(route('admin.assignments.index', ['assignment' => $this->assignment->id, 'status' => 'all']))
            ->assertOk()->assertViewHas('stats', fn ($s) => $s['submitted'] === 1 && $s['missing'] === 0);
        $this->actingAs($this->teacher)->get(route('admin.assignments.submissions.show', $sub))->assertOk()->assertSee('My essay');
        $this->actingAs($this->teacher)->get(route('admin.grading.index'))->assertOk()->assertSee('Assignments');
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertOk()->assertSee('Essay 1')->assertViewHas('stats', fn ($s) => $s['pending_grading'] === 1);
        $this->actingAs($this->teacher)->get(route('admin.courses.students', $this->course))->assertOk()->assertSee('Assignment results');
        $this->actingAs($this->teacher)->get(route('admin.courses.students.show', [$this->course, $this->student]))->assertOk()->assertSee('Waiting for grading');
        $this->actingAs($this->admin)->get(route('admin.assignments.index'))->assertOk()->assertSee($this->student->name);

        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'grade', 'marks' => 60])
            ->assertSessionHasErrors('marks');
        $this->assertSame(1, $this->teacher->fresh()->pendingGradingCount());
    }

    public function test_student_pages_show_assignment(): void
    {
        $this->actingAs($this->student)->get(route('student.assignments.index'))->assertOk()->assertSee('Essay 1')->assertSee('To do');
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertSee('Essay 1')->assertSee('Coming up');
        $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()->assertSee('Due ' . $this->assignment->due_at->format('M j'));
        $this->assertSame(1, $this->student->assignmentsToDoCount());

        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'Done']);
        $this->assertSame(0, $this->student->fresh()->assignmentsToDoCount());
        $this->actingAs($this->student)->get(route('student.assignments.index'))->assertSee('Waiting for grading');
    }

    public function test_admin_preview_and_course_duplicate(): void
    {
        $this->actingAs($this->admin)->get(route('admin.lessons.preview', $this->lesson))->assertOk()->assertSee('Write 500 words');

        $this->actingAs($this->student)->post($this->submitUrl(), ['text_answer' => 'Done']);

        $this->actingAs($this->teacher);
        $copy = app(CourseDuplicator::class)->duplicate($this->course);
        $copied = Assignment::where('course_id', $copy->id)->first();

        $this->assertNotNull($copied);
        $this->assertFalse($copied->is_published);
        $this->assertSame(50, $copied->max_marks);
        $this->assertSame(0, $copied->submissions()->count());
    }

    public function test_deleting_lesson_removes_assignment_files(): void
    {
        $this->actingAs($this->student)->post($this->submitUrl(), ['files' => [UploadedFile::fake()->create('essay.pdf', 10)]]);
        $path = AssignmentSubmission::first()->files[0]['path'];
        Storage::disk('local')->assertExists($path);

        $this->lesson->delete();

        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, Assignment::count());
        $this->assertSame(0, AssignmentSubmission::count());
    }
}
