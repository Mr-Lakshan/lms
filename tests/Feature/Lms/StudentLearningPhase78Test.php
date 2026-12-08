<?php

namespace Tests\Feature\Lms;

use App\Livewire\TakeQuiz;
use App\Models\Certificate;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\Organization;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\ProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StudentLearningPhase78Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $course;
    protected Lesson $l1;
    protected Lesson $l2;
    protected Lesson $quizLesson;
    protected Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->setUpOrganization();

        // Course: chapter 1 (text, video[free preview]) + chapter 2 (quiz lesson)
        $this->course = $this->makeCourse(['title' => 'Learning Laravel']);
        $c1 = Chapter::create(['course_id' => $this->course->id, 'title' => 'Basics', 'order' => 1]);
        $c2 = Chapter::create(['course_id' => $this->course->id, 'title' => 'Check', 'order' => 2]);
        $this->l1 = Lesson::create(['chapter_id' => $c1->id, 'title' => 'Routing', 'content_type' => 'text', 'content' => '<p>Routes map URLs.</p>', 'order' => 1]);
        $this->l2 = Lesson::create(['chapter_id' => $c1->id, 'title' => 'Intro video', 'content_type' => 'video', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'order' => 2, 'is_free' => true]);
        $this->quizLesson = Lesson::create(['chapter_id' => $c2->id, 'title' => 'Basics quiz', 'content_type' => 'quiz', 'order' => 1]);
        $this->quiz = Quiz::create(['lesson_id' => $this->quizLesson->id, 'title' => 'Basics quiz', 'passing_score' => 50, 'is_published' => true]);
        Question::create(['quiz_id' => $this->quiz->id, 'type' => 'true_false', 'question_text' => 'Routes live in routes/web.php', 'options' => ['True', 'False'], 'correct_answers' => ['true'], 'points' => 1, 'order' => 1]);
    }

    private function enrollStudent(): Enrollment
    {
        return app(ProgressService::class)->enroll($this->student, $this->course);
    }

    private function passQuiz(Quiz $quiz, bool $pass = true): QuizAttempt
    {
        $q = $quiz->questions()->first();
        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])
            ->set("answers.{$q->id}", $pass ? 'true' : 'false')
            ->call('submitQuiz');

        return QuizAttempt::where('quiz_id', $quiz->id)->latest('id')->first();
    }

    /* ---------- 7.2 Catalog & enrollment ---------- */

    public function test_catalog_lists_only_published_courses_of_my_organization(): void
    {
        $this->makeCourse(['title' => 'Draft Secret', 'status' => 'draft']);
        $other = Organization::create(['name' => 'Other']);
        $this->makeCourse(['title' => 'Other Org Course'], $other, $this->makeUser('teacher', $other));

        $this->actingAs($this->student)->get(route('student.courses.index'))
            ->assertOk()
            ->assertSee('Learning Laravel')
            ->assertDontSee('Draft Secret')
            ->assertDontSee('Other Org Course');
    }

    public function test_student_can_self_enroll_in_a_free_course_and_lands_on_first_lesson(): void
    {
        $this->actingAs($this->student)
            ->post(route('student.courses.enroll', $this->course))
            ->assertRedirect(route('student.courses.lesson', [$this->course, $this->l1]));

        $this->assertDatabaseHas('enrollments', ['user_id' => $this->student->id, 'course_id' => $this->course->id, 'status' => 'active']);
    }

    public function test_paid_full_and_foreign_courses_cannot_be_self_enrolled(): void
    {
        $paid = $this->makeCourse(['title' => 'Paid', 'price' => 49]);
        $full = $this->makeCourse(['title' => 'Full', 'max_students' => 1]);
        Enrollment::create(['user_id' => $this->makeUser('student', $this->org)->id, 'course_id' => $full->id]);
        $other = Organization::create(['name' => 'Other']);
        $foreign = $this->makeCourse(['title' => 'Foreign'], $other, $this->makeUser('teacher', $other));

        $this->actingAs($this->student);
        $this->post(route('student.courses.enroll', $paid))->assertSessionHas('error');
        $this->post(route('student.courses.enroll', $full))->assertSessionHas('error', 'This course is full.');
        $this->post(route('student.courses.enroll', $foreign))->assertSessionHas('error');
        $this->get(route('student.courses.show', $foreign))->assertNotFound();

        $this->assertSame(0, Enrollment::where('user_id', $this->student->id)->count());
    }

    public function test_course_page_shows_outline_with_free_preview_and_locks(): void
    {
        $this->actingAs($this->student)->get(route('student.courses.show', $this->course))
            ->assertOk()
            ->assertSee('Enroll now')
            ->assertSee('Routing')
            ->assertSee('Free preview');

        // Free preview lesson opens without enrolling; others redirect.
        $this->get(route('student.courses.lesson', [$this->course, $this->l2]))->assertOk()->assertSee('Free preview.');
        $this->get(route('student.courses.lesson', [$this->course, $this->l1]))->assertRedirect(route('student.courses.show', $this->course));
        $this->assertSame(0, LessonProgress::count()); // previews aren't tracked
    }

    public function test_unpublished_lessons_are_hidden_and_inaccessible(): void
    {
        $this->l1->update(['is_published' => false]);
        $this->enrollStudent();

        $this->actingAs($this->student);
        $this->get(route('student.courses.show', $this->course))->assertOk()->assertDontSee('Routing');
        $this->get(route('student.courses.lesson', [$this->course, $this->l1]))->assertRedirect();
    }

    /* ---------- 7.2 / 8 Player & progress ---------- */

    public function test_player_tracks_views_time_and_completion(): void
    {
        $enrollment = $this->enrollStudent();
        $this->actingAs($this->student);

        $this->get(route('student.courses.lesson', [$this->course, $this->l1]))
            ->assertOk()->assertSee('Routes map URLs.', false)->assertSee('Mark complete');
        $this->assertSame($this->l1->id, $enrollment->fresh()->last_lesson_id);

        $this->post(route('student.courses.lesson.heartbeat', [$this->course, $this->l1]), ['seconds' => 30])->assertNoContent();
        $this->post(route('student.courses.lesson.heartbeat', [$this->course, $this->l1]), ['seconds' => 9999])->assertNoContent();
        $this->assertSame(150, LessonProgress::where('lesson_id', $this->l1->id)->value('time_spent_seconds')); // 30 + capped 120

        $this->post(route('student.courses.lesson.complete', [$this->course, $this->l1]))
            ->assertRedirect(route('student.courses.lesson', [$this->course, $this->l2]));
        $this->assertEquals(33.33, (float) $enrollment->fresh()->progress_percentage);

        $this->delete(route('student.courses.lesson.incomplete', [$this->course, $this->l1]));
        $this->assertEquals(0, (float) $enrollment->fresh()->progress_percentage);
    }

    public function test_quiz_lesson_completes_only_by_passing_the_quiz(): void
    {
        $enrollment = $this->enrollStudent();
        $this->actingAs($this->student);

        $this->get(route('student.courses.lesson', [$this->course, $this->quizLesson]))
            ->assertOk()->assertSee('Start quiz')->assertDontSee('Mark complete');

        $this->post(route('student.courses.lesson.complete', [$this->course, $this->quizLesson]))->assertSessionHas('error');
        $this->assertEquals(0, (float) $enrollment->fresh()->progress_percentage);

        $this->passQuiz($this->quiz, false);
        $this->assertEquals(0, (float) $enrollment->fresh()->progress_percentage);

        $this->passQuiz($this->quiz, true);
        $this->assertEquals(33.33, (float) $enrollment->fresh()->progress_percentage);
        $this->assertNotNull(LessonProgress::where('lesson_id', $this->quizLesson->id)->value('completed_at'));
    }

    public function test_manually_graded_quiz_completes_lesson_after_teacher_grades_it(): void
    {
        $essay = Question::create(['quiz_id' => $this->quiz->id, 'type' => 'essay', 'question_text' => 'Explain middleware', 'points' => 4, 'order' => 2]);
        $enrollment = $this->enrollStudent();

        $this->actingAs($this->student);
        $tf = $this->quiz->questions()->where('type', 'true_false')->first();
        Livewire::test(TakeQuiz::class, ['quizId' => $this->quiz->id])
            ->set("answers.{$tf->id}", 'true')
            ->set("answers.{$essay->id}", 'Middleware filters requests.')
            ->call('submitQuiz');

        $attempt = QuizAttempt::firstOrFail();
        $this->assertSame('completed', $attempt->status);
        $this->assertEquals(0, (float) $enrollment->fresh()->progress_percentage);

        $response = $attempt->responses()->where('question_id', $essay->id)->first();
        $this->actingAs($this->teacher)->put(route('admin.grading.update', $attempt), ['grades' => [$response->id => ['points' => 3]]]);

        $this->assertTrue($attempt->fresh()->passed);
        $this->assertEquals(33.33, (float) $enrollment->fresh()->progress_percentage);
    }

    public function test_completing_every_item_completes_course_and_issues_one_certificate(): void
    {
        $final = Quiz::create(['course_id' => $this->course->id, 'title' => 'Final Exam', 'passing_score' => 50, 'is_published' => true]);
        Question::create(['quiz_id' => $final->id, 'type' => 'true_false', 'question_text' => 'Laravel is PHP', 'options' => ['True', 'False'], 'correct_answers' => ['true'], 'points' => 1, 'order' => 1]);
        $enrollment = $this->enrollStudent();
        $this->actingAs($this->student);

        $this->post(route('student.courses.lesson.complete', [$this->course, $this->l1]));
        $this->post(route('student.courses.lesson.complete', [$this->course, $this->l2]));
        $this->passQuiz($this->quiz);
        $this->assertSame('active', $enrollment->fresh()->status);
        $this->assertEquals(75, (float) $enrollment->fresh()->progress_percentage);

        $this->get(route('student.courses.quiz', [$this->course, $final]))->assertOk()->assertSee('Final Exam')->assertSee('Start quiz');
        $this->passQuiz($final);

        $enrollment->refresh();
        $this->assertSame('completed', $enrollment->status);
        $this->assertEquals(100, (float) $enrollment->progress_percentage);
        $this->assertNotNull($enrollment->completed_at);

        $certificate = Certificate::where('user_id', $this->student->id)->firstOrFail();
        $this->assertSame('Learning Laravel', $certificate->course_title);
        $this->assertEquals(100, (float) $certificate->score);

        // Recalculating again never issues a second certificate.
        app(ProgressService::class)->recalculate($enrollment);
        $this->assertSame(1, Certificate::count());

        $this->get(route('student.courses.show', $this->course))->assertSee('View certificate')->assertSee('Review course');
    }

    public function test_resume_goes_to_last_unfinished_lesson_then_first_incomplete(): void
    {
        $enrollment = $this->enrollStudent();
        $this->actingAs($this->student);

        $this->get(route('student.courses.resume', $this->course))->assertRedirect(route('student.courses.lesson', [$this->course, $this->l1]));

        $this->get(route('student.courses.lesson', [$this->course, $this->l2])); // open lesson 2
        $this->get(route('student.courses.resume', $this->course))->assertRedirect(route('student.courses.lesson', [$this->course, $this->l2]));

        $this->post(route('student.courses.lesson.complete', [$this->course, $this->l2]));
        $this->get(route('student.courses.resume', $this->course))->assertRedirect(route('student.courses.lesson', [$this->course, $this->l1]));
    }

    public function test_unenroll_revokes_access_and_rejoining_restores_progress(): void
    {
        $this->enrollStudent();
        $this->actingAs($this->student);
        $this->post(route('student.courses.lesson.complete', [$this->course, $this->l1]));

        $this->delete(route('student.courses.unenroll', $this->course))->assertRedirect(route('student.courses.mine'));
        $this->assertSame('dropped', Enrollment::first()->status);
        $this->get(route('student.courses.lesson', [$this->course, $this->l1]))->assertRedirect(route('student.courses.show', $this->course));
        $this->get(route('student.courses.show', $this->course))->assertSee('Rejoin course');

        $this->post(route('student.courses.enroll', $this->course));
        $enrollment = Enrollment::first();
        $this->assertSame('active', $enrollment->status);
        $this->assertEquals(33.33, (float) $enrollment->progress_percentage);
    }

    public function test_quiz_requires_enrollment_unless_lesson_is_a_free_preview(): void
    {
        $this->actingAs($this->student);
        Livewire::test(TakeQuiz::class, ['quizId' => $this->quiz->id])
            ->assertRedirect(route('student.courses.show', $this->course));
        $this->assertSame(0, QuizAttempt::count());

        $this->quizLesson->update(['is_free' => true]);
        Livewire::test(TakeQuiz::class, ['quizId' => $this->quiz->id])->assertNoRedirect();
        $this->assertSame(1, QuizAttempt::count());
    }

    /* ---------- 7.1 Dashboard / 7.4 Profile ---------- */

    public function test_dashboard_and_my_learning_show_enrolled_courses_and_quizzes(): void
    {
        $this->enrollStudent();
        $this->actingAs($this->student);
        $this->get(route('student.courses.lesson', [$this->course, $this->l1]));

        $this->get(route('student.dashboard'))->assertOk()
            ->assertSee('Learning Laravel')
            ->assertSee('Coming up')
            ->assertSee('Basics quiz')
            ->assertSee('Opened Routing');

        $this->get(route('student.courses.mine'))->assertOk()->assertSee('Learning Laravel')->assertSee('Start');
    }

    public function test_profile_update_avatar_and_password(): void
    {
        $this->actingAs($this->student);
        $this->get(route('student.profile'))->assertOk()->assertSee('Change password');

        $this->patch(route('student.profile.update'), [
            'name' => 'Renamed Student',
            'email' => $this->student->email,
            'phone' => '+91 99999 00000',
            'avatar' => UploadedFile::fake()->image('me.jpg', 1200, 1200),
        ])->assertRedirect(route('student.profile'));

        $user = $this->student->fresh();
        $this->assertSame('Renamed Student', $user->name);
        Storage::disk('public')->assertExists($user->avatar);
        $this->assertDatabaseHas('media', ['path' => $user->avatar, 'collection' => 'avatar']);

        $this->put(route('student.profile.password'), ['current_password' => 'wrong', 'password' => 'NewPass123!', 'password_confirmation' => 'NewPass123!'])
            ->assertSessionHasErrorsIn('password', 'current_password');

        $this->put(route('student.profile.password'), ['current_password' => 'password', 'password' => 'NewPass123!', 'password_confirmation' => 'NewPass123!'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('NewPass123!', $user->fresh()->password));
    }

    public function test_email_must_be_unique_on_profile(): void
    {
        $this->actingAs($this->student)
            ->patch(route('student.profile.update'), ['name' => 'X', 'email' => $this->admin->email])
            ->assertSessionHasErrors('email');
    }

    /* ---------- 7.5 Certificates ---------- */

    private function issueCertificate(): Certificate
    {
        $enrollment = $this->enrollStudent();
        $enrollment->update(['status' => 'completed', 'completed_at' => now()]);

        return app(\App\Services\CertificateService::class)->issue($enrollment);
    }

    public function test_certificate_pages_pdf_and_public_verification(): void
    {
        $this->org->update(['certificate_signatory_name' => 'Dr. Anna Sharma']);
        $certificate = $this->issueCertificate();

        $this->actingAs($this->student);
        $this->get(route('student.certificates.index'))->assertOk()->assertSee('Learning Laravel');
        $this->get(route('student.certificates.show', $certificate))->assertOk()
            ->assertSee($certificate->verify_url)->assertSee('linkedin.com/profile/add', false);

        $pdf = $this->get(route('student.certificates.download', $certificate));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Another student can't see or download it.
        $this->actingAs($this->makeUser('student', $this->org));
        $this->get(route('student.certificates.show', $certificate))->assertNotFound();
        $this->get(route('student.certificates.download', $certificate))->assertNotFound();

        // Public verification works logged out, by code or number.
        auth()->logout();
        $this->get(route('certificates.verify', $certificate->verification_code))->assertOk()->assertSee('This certificate is valid.')->assertSee($this->student->name);
        $this->get(route('certificates.verify', $certificate->certificate_number))->assertOk()->assertSee('This certificate is valid.');
        $this->get(route('certificates.verify.form', ['code' => $certificate->verification_code]))->assertRedirect(route('certificates.verify', $certificate->verification_code));
        $this->get(route('certificates.verify', 'nope-not-real'))->assertOk()->assertSee('No certificate found');

        $certificate->update(['revoked_at' => now()]);
        $this->get(route('certificates.verify', $certificate->verification_code))->assertSee('was revoked');
    }

    /* ---------- Admin side ---------- */

    public function test_admin_enrolling_a_dropped_student_restores_progress_and_completion_issues_certificate(): void
    {
        $enrollment = $this->enrollStudent();
        $this->actingAs($this->student)->post(route('student.courses.lesson.complete', [$this->course, $this->l1]));
        $enrollment->update(['status' => 'dropped']);

        $this->actingAs($this->admin);
        $this->get(route('admin.courses.students', $this->course))->assertOk()->assertSee($this->student->email);
        $this->post(route('admin.courses.enroll', $this->course), ['user_ids' => [$this->student->id]])->assertSessionHas('success');

        $enrollment->refresh();
        $this->assertSame('active', $enrollment->status);
        $this->assertEquals(33.33, (float) $enrollment->progress_percentage);
        $this->get(route('admin.courses.students', $this->course))->assertSee('1 lesson done');

        $this->patch(route('admin.courses.enrollments.update', [$this->course, $enrollment]), ['status' => 'completed']);
        $this->assertDatabaseHas('certificates', ['user_id' => $this->student->id, 'course_id' => $this->course->id]);
    }

    public function test_certificate_signatory_is_saved_in_settings(): void
    {
        $this->actingAs($this->admin)->put(route('admin.settings.update'), [
            'name' => $this->org->name,
            'certificate_signatory_name' => 'Dr. Anna Sharma',
            'certificate_signatory_title' => 'Director',
        ])->assertRedirect(route('admin.settings.index'));

        $this->assertSame('Director', $this->org->fresh()->certificate_signatory_title);
    }
}
