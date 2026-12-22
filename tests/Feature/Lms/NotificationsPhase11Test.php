<?php

namespace Tests\Feature\Lms;

use App\Livewire\TakeQuiz;
use App\Mail\NotificationMail;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationsPhase11Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->setUpOrganization();
        $this->course = $this->makeCourse(['title' => 'Biology']);
        // A second lesson, so passing one graded item doesn't finish the course.
        $this->makeLesson($this->course, ['title' => 'Reading', 'is_published' => true]);
        $this->enroll($this->student, $this->course);
    }

    private function enroll(User $user, Course $course): Enrollment
    {
        return Enrollment::create(['user_id' => $user->id, 'course_id' => $course->id, 'status' => 'active', 'enrolled_at' => now()]);
    }

    private function types(User $user): array
    {
        // Sorted: several can share a timestamp, and databases break the tie differently.
        // Gamification notifications (badges, level ups) are covered in GamificationPhase13Test.
        return $user->fresh()->notifications()->get()->pluck('data.type')
            ->reject(fn ($t) => in_array($t, ['badge_earned', 'level_up'], true))->sort()->values()->all();
    }

    private function makeAssignment(array $attrs = []): Assignment
    {
        $lesson = $this->makeLesson($this->course, ['title' => 'Essay', 'content_type' => 'assignment', 'is_published' => true]);

        return Assignment::create(array_merge([
            'course_id' => $this->course->id, 'lesson_id' => $lesson->id, 'title' => 'Essay', 'instructions' => 'Write',
            'submission_type' => 'text', 'max_marks' => 10, 'pass_marks' => 5, 'due_at' => now()->addDays(3),
            'allow_late' => true, 'allow_resubmission' => true, 'is_published' => true,
        ], $attrs));
    }

    /* ---------- Bell, list, settings ---------- */

    public function test_new_message_reaches_bell_list_and_email(): void
    {
        $this->actingAs($this->student)->post(route('messages.store'), ['to' => (string) $this->teacher->id, 'body' => 'Question about lesson 2'])->assertRedirect();

        $this->assertSame(['new_message'], $this->types($this->teacher));
        Mail::assertSent(NotificationMail::class, fn ($m) => $m->hasTo($this->teacher->email));
        $this->assertSame([], $this->types($this->student)); // the sender gets nothing

        $this->actingAs($this->teacher)->getJson(route('notifications.count'))->assertOk()->assertJson(['unread' => 1]);
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertOk()->assertSee('New message from ' . $this->student->name);

        $n = $this->teacher->notifications()->first();
        $this->actingAs($this->teacher)->get(route('notifications.open', $n->id))->assertRedirect();
        $this->assertNotNull($n->fresh()->read_at);
        $this->actingAs($this->teacher)->getJson(route('notifications.count'))->assertJson(['unread' => 0]);
    }

    public function test_list_mark_all_clear_and_privacy(): void
    {
        $this->actingAs($this->student)->post(route('messages.store'), ['to' => (string) $this->teacher->id, 'body' => 'One']);
        $this->actingAs($this->admin)->post(route('messages.store'), ['to' => (string) $this->teacher->id, 'body' => 'Two']);
        $this->assertSame(2, $this->teacher->unreadNotifications()->count());

        $this->actingAs($this->teacher)->get(route('notifications.index'))->assertOk()->assertSee('2 unread');
        $this->actingAs($this->teacher)->get(route('notifications.index', ['unread' => 1]))->assertOk()
            ->assertViewHas('notifications', fn ($p) => $p->total() === 2);

        // Someone else can't open it.
        $id = $this->teacher->notifications()->first()->id;
        $this->actingAs($this->student)->get(route('notifications.open', $id))->assertNotFound();

        $this->actingAs($this->teacher)->post(route('notifications.read-all'))->assertRedirect();
        $this->assertSame(0, $this->teacher->unreadNotifications()->count());

        $this->actingAs($this->teacher)->delete(route('notifications.clear-read'))->assertRedirect();
        $this->assertSame(0, $this->teacher->notifications()->count());
    }

    public function test_preferences_turn_channels_off_per_type(): void
    {
        $this->actingAs($this->teacher)->get(route('notifications.preferences'))->assertOk()
            ->assertSee('New messages')->assertSee('Assignment submissions')->assertDontSee('Certificates');
        $this->actingAs($this->student)->get(route('notifications.preferences'))->assertOk()->assertSee('Certificates')->assertDontSee('Quizzes to grade');

        // Teacher keeps in-app messages but turns email off.
        $this->actingAs($this->teacher)->put(route('notifications.preferences.update'), [
            'prefs' => ['new_message' => ['database' => 1], 'announcement' => ['database' => 1, 'mail' => 1]],
        ])->assertRedirect();

        $this->actingAs($this->student)->post(route('messages.store'), ['to' => (string) $this->teacher->id, 'body' => 'Hi']);
        $this->assertSame(['new_message'], $this->types($this->teacher));
        Mail::assertNotSent(NotificationMail::class);

        // Everything off → nothing at all.
        $this->actingAs($this->teacher)->put(route('notifications.preferences.update'), ['prefs' => []]);
        $this->teacher->notifications()->delete();
        $this->actingAs($this->admin)->post(route('messages.store'), ['to' => (string) $this->teacher->id, 'body' => 'Hello again']);
        $this->assertSame([], $this->types($this->teacher));
    }

    public function test_every_role_sees_the_bell_and_pages(): void
    {
        foreach ([$this->admin, $this->teacher, $this->student] as $user) {
            $this->actingAs($user)->get(route('notifications.index'))->assertOk()->assertSee('Notifications');
            $this->actingAs($user)->get(route('notifications.preferences'))->assertOk();
        }
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertSee("You're all caught up.");
    }

    /* ---------- Hooks ---------- */

    public function test_assignment_submit_grade_and_return_notify(): void
    {
        $assignment = $this->makeAssignment();
        $lesson = $assignment->lesson;

        $this->actingAs($this->student)->post(route('student.assignments.submit', [$this->course, $lesson]), ['text_answer' => 'My work'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['assignment_submitted'], $this->types($this->teacher));
        // Staff default: in-app only.
        Mail::assertNotSent(NotificationMail::class, fn ($m) => $m->hasTo($this->teacher->email));

        $sub = AssignmentSubmission::firstOrFail();
        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'return', 'feedback' => 'Add sources']);
        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'grade', 'marks' => 8, 'feedback' => 'Good']);

        $this->assertSame(['assignment_graded', 'assignment_graded'], $this->types($this->student));
        Mail::assertSent(NotificationMail::class, fn ($m) => $m->hasTo($this->student->email));
        $titles = $this->student->notifications()->get()->pluck('data.title')->implode(' | ');
        $this->assertStringContainsString('returned', strtolower($titles));
        $this->assertStringContainsString('graded', strtolower($titles));
    }

    public function test_quiz_review_and_grading_notify(): void
    {
        $quiz = $this->makeQuiz($this->course, ['max_attempts' => 3]);
        [$single, $multi, $tf, $essay] = $quiz->questions->all();

        $this->actingAs($this->student);
        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])
            ->set("answers.{$single->id}", '1')->set("answers.{$multi->id}", ['0'])
            ->set("answers.{$tf->id}", 'true')->set("answers.{$essay->id}", 'Because')
            ->call('submitQuiz');

        $attempt = QuizAttempt::firstOrFail();
        $this->assertSame('completed', $attempt->status);
        $this->assertSame(['quiz_needs_grading'], $this->types($this->teacher));
        $this->assertSame([], $this->types($this->student));

        $response = $attempt->responses()->where('question_id', $essay->id)->first();
        $this->actingAs($this->teacher)->put(route('admin.grading.update', $attempt), ['grades' => [$response->id => ['points' => 4]]]);
        $this->assertSame(['quiz_graded'], $this->types($this->student));

        // A quiz marked automatically doesn't bother the teacher.
        $this->teacher->notifications()->delete();
        $auto = $this->makeQuiz($this->course, ['title' => 'Auto'], false);
        $this->actingAs($this->student);
        Livewire::test(TakeQuiz::class, ['quizId' => $auto->id])->call('submitQuiz');
        $this->assertSame([], $this->types($this->teacher));
    }

    public function test_enrolment_by_staff_and_certificate_notify(): void
    {
        $new = $this->makeUser('student', $this->org);
        $this->actingAs($this->admin)->post(route('admin.courses.enroll', $this->course), ['user_ids' => [$new->id]])->assertSessionHasNoErrors();
        $this->assertSame(['enrolled'], $this->types($new));

        $enrollment = Enrollment::where('user_id', $new->id)->first();
        $enrollment->update(['status' => 'completed', 'completed_at' => now()]);
        app(CertificateService::class)->issue($enrollment);
        app(CertificateService::class)->issue($enrollment); // second call returns the same certificate
        $this->assertSame(['certificate', 'enrolled'], $this->types($new));
    }

    public function test_inactive_users_get_nothing(): void
    {
        $this->teacher->update(['is_active' => false]);
        $this->actingAs($this->student)->post(route('messages.store'), ['to' => (string) $this->admin->id, 'body' => 'Hi']);
        $assignment = $this->makeAssignment();
        $this->actingAs($this->student)->post(route('student.assignments.submit', [$this->course, $assignment->lesson]), ['text_answer' => 'Work']);
        $this->assertSame([], $this->types($this->teacher));
    }

    /* ---------- Due-date reminders ---------- */

    public function test_assignment_reminders_are_sent_once(): void
    {
        $soon = $this->makeAssignment(['title' => 'Due soon', 'due_at' => now()->addHours(10)]);
        $this->makeAssignment(['title' => 'Due later', 'due_at' => now()->addDays(4)]);
        $this->makeAssignment(['title' => 'Draft', 'due_at' => now()->addHours(5), 'is_published' => false]);

        $done = $this->makeUser('student', $this->org);
        $this->enroll($done, $this->course);
        AssignmentSubmission::create(['assignment_id' => $soon->id, 'user_id' => $done->id, 'status' => 'submitted', 'text_answer' => 'x', 'submitted_at' => now()]);

        $dropped = $this->makeUser('student', $this->org);
        Enrollment::create(['user_id' => $dropped->id, 'course_id' => $this->course->id, 'status' => 'dropped', 'enrolled_at' => now()]);

        $this->artisan('lms:assignment-reminders')->expectsOutputToContain('Sent 1 reminder')->assertSuccessful();
        $this->artisan('lms:assignment-reminders')->expectsOutputToContain('Sent 0 reminder')->assertSuccessful();

        $this->assertSame(['assignment_due'], $this->types($this->student));
        $this->assertStringContainsString('Due soon', $this->student->notifications()->first()->data['title']);
        $this->assertSame([], $this->types($done));
        $this->assertSame([], $this->types($dropped));
        Mail::assertSent(NotificationMail::class, fn ($m) => $m->hasTo($this->student->email));
    }

    public function test_reminder_is_scheduled_hourly(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('lms:assignment-reminders')->assertSuccessful();
    }
}
