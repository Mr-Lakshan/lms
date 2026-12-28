<?php

namespace Tests\Feature\Lms;

use App\Livewire\CourseContent;
use App\Livewire\CourseList;
use App\Livewire\CreateCourse;
use App\Livewire\EditCourse;
use App\Livewire\QuizBuilder;
use App\Mail\AnnouncementMail;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Message;
use App\Models\Organization;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class TeacherPhase6Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected User $otherTeacher;
    protected Course $mine;
    protected Course $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
        $this->otherTeacher = $this->makeUser('teacher', $this->org, ['name' => 'Other Teacher']);
        $this->mine = $this->makeCourse(['title' => 'My Own Course']);
        $this->theirs = $this->makeCourse(['title' => 'Someone Elses Course'], null, $this->otherTeacher);
    }

    private function enroll(User $student, Course $course, array $attrs = []): Enrollment
    {
        return Enrollment::create(array_merge(['user_id' => $student->id, 'course_id' => $course->id, 'status' => 'active', 'enrolled_at' => now()], $attrs));
    }

    /* ---------- 6.1 Teacher dashboard ---------- */

    public function test_dashboard_shows_only_my_courses_and_stats(): void
    {
        $this->enroll($this->student, $this->mine, ['progress_percentage' => 40, 'enrolled_at' => now()->subDays(10), 'last_accessed_at' => now()->subDays(9)]);
        $quiz = $this->makeQuiz($this->mine);
        QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'started_at' => now()->subHour(), 'completed_at' => now(), 'status' => 'completed', 'score' => 5, 'max_score' => 10, 'percentage' => 50]);

        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('My Own Course')
            ->assertDontSee('Someone Elses Course')
            ->assertSee('Waiting for grading')
            ->assertSee('Chapter Quiz')
            ->assertSee('may need a nudge')
            ->assertSee($this->student->name)
            ->assertViewHas('stats', fn ($s) => $s['total_courses'] === 1 && $s['students'] === 1 && $s['pending_grading'] === 1);
    }

    /* ---------- 6.2 Course management scoped to own courses ---------- */

    public function test_teacher_sees_and_manages_only_own_courses(): void
    {
        $this->actingAs($this->teacher);

        $this->get(route('admin.courses.index'))->assertOk();
        Livewire::test(CourseList::class)->assertSee('My Own Course')->assertDontSee('Someone Elses Course');

        foreach (['admin.courses.edit', 'admin.courses.content', 'admin.courses.students'] as $name) {
            $this->get(route($name, $this->mine))->assertOk();
            $this->get(route($name, $this->theirs))->assertForbidden();
        }

        $this->get(route('admin.courses.students.show', [$this->theirs, $this->student]))->assertForbidden();
    }

    public function test_teacher_cannot_reach_admin_only_pages(): void
    {
        $this->actingAs($this->teacher);

        foreach (['admin.dashboard', 'admin.users.index', 'admin.settings.index', 'admin.media.index'] as $name) {
            $this->get(route($name))->assertRedirect();
        }

        $this->post(route('admin.courses.enroll', $this->mine), ['user_ids' => [$this->student->id]])->assertForbidden(); // Phase 14.1: needs the "Enroll students" permission
        $this->assertDatabaseMissing('enrollments', ['user_id' => $this->student->id, 'course_id' => $this->mine->id]);
    }

    public function test_teacher_cannot_delete_but_can_duplicate_own_course(): void
    {
        $this->actingAs($this->teacher);

        Livewire::test(CourseList::class)
            ->call('confirmDelete', $this->mine->id)
            ->call('deleteCourse');
        $this->assertDatabaseHas('courses', ['id' => $this->mine->id, 'deleted_at' => null]);

        Livewire::test(CourseList::class)->call('duplicateCourse', $this->theirs->id);
        $this->assertSame(1, Course::where('teacher_id', $this->otherTeacher->id)->count());

        Livewire::test(CourseList::class)->call('duplicateCourse', $this->mine->id);
        $this->assertSame(2, Course::where('teacher_id', $this->teacher->id)->count());
    }

    public function test_new_course_is_always_assigned_to_the_teacher(): void
    {
        $this->actingAs($this->teacher);

        Livewire::test(CreateCourse::class)
            ->set('title', 'Teacher Made')
            ->set('description', 'A course created by a teacher.')
            ->set('teacher_id', $this->otherTeacher->id)
            ->call('save')
            ->assertHasErrors('teacher_id');

        Livewire::test(CreateCourse::class)
            ->set('title', 'Teacher Made')
            ->set('description', 'A course created by a teacher.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('courses', ['title' => 'Teacher Made', 'teacher_id' => $this->teacher->id, 'organization_id' => $this->org->id]);
    }

    public function test_builders_reject_other_teachers_courses(): void
    {
        $this->actingAs($this->teacher);
        $theirQuiz = $this->makeQuiz($this->theirs);

        Livewire::test(CourseContent::class, ['courseId' => $this->theirs->id])->assertForbidden();
        Livewire::test(EditCourse::class, ['courseId' => $this->theirs->id])->assertForbidden();
        Livewire::test(QuizBuilder::class, ['quizId' => $theirQuiz->id])->assertForbidden();

        $this->get(route('admin.lessons.quiz', $theirQuiz->lesson))->assertForbidden();
        $this->get(route('admin.quizzes.edit', $theirQuiz))->assertForbidden();

        // Own course works, and the locked course id can't be swapped from the browser.
        $component = Livewire::test(CourseContent::class, ['courseId' => $this->mine->id])->assertOk();
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        $component->set('courseId', $this->theirs->id);
    }

    public function test_students_page_is_read_only_for_teachers_and_shows_progress(): void
    {
        $this->enroll($this->student, $this->mine, ['progress_percentage' => 50]);
        $this->makeLesson($this->mine, ['title' => 'Routing Basics']);

        $this->actingAs($this->teacher)->get(route('admin.courses.students', $this->mine))
            ->assertOk()
            ->assertSee($this->student->name)
            ->assertSee('Reach your students')
            ->assertDontSee('Enroll Students')
            ->assertDontSee('Remove');

        $this->actingAs($this->teacher)->get(route('admin.courses.students.show', [$this->mine, $this->student]))
            ->assertOk()
            ->assertSee('Routing Basics')
            ->assertSee($this->student->name);

        // Not enrolled → 404
        $outsider = $this->makeUser('student', $this->org);
        $this->actingAs($this->teacher)->get(route('admin.courses.students.show', [$this->mine, $outsider]))->assertNotFound();

        // Admin still has the enroll form.
        $this->actingAs($this->admin)->get(route('admin.courses.students', $this->mine))->assertSee('Enroll Students');
    }

    /* ---------- 6.3 Announcements ---------- */

    public function test_teacher_posts_announcement_to_own_course_and_emails_students(): void
    {
        Mail::fake();
        $this->enroll($this->student, $this->mine);
        $notEnrolled = $this->makeUser('student', $this->org);

        $this->actingAs($this->teacher)->post(route('admin.announcements.store'), [
            'course_id' => $this->mine->id,
            'title' => 'Exam next week',
            'body' => 'Please revise chapters 1 to 3.',
            'send_email' => 1,
        ])->assertRedirect()->assertSessionHas('success');

        $announcement = Announcement::firstOrFail();
        $this->assertSame(1, $announcement->emailed_count);
        Mail::assertSent(AnnouncementMail::class, fn ($m) => $m->hasTo($this->student->email));
        Mail::assertNotSent(AnnouncementMail::class, fn ($m) => $m->hasTo($notEnrolled->email));

        // Enrolled student sees it on the dashboard, course page and announcements page.
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertSee('Exam next week');
        $this->actingAs($this->student)->get(route('student.courses.show', $this->mine))->assertSee('Exam next week');
        $this->actingAs($this->student)->get(route('student.announcements'))->assertSee('Exam next week');

        // Others don't.
        $this->actingAs($notEnrolled)->get(route('student.announcements'))->assertDontSee('Exam next week');
    }

    public function test_teacher_cannot_post_to_other_courses_or_organization_wide(): void
    {
        $this->actingAs($this->teacher);

        $this->post(route('admin.announcements.store'), ['course_id' => $this->theirs->id, 'title' => 'Hijack', 'body' => 'Nope'])
            ->assertSessionHasErrors('course_id');
        $this->post(route('admin.announcements.store'), ['title' => 'Everyone', 'body' => 'Nope'])
            ->assertSessionHasErrors('course_id');
        $this->assertSame(0, Announcement::count());

        $theirs = Announcement::create(['organization_id' => $this->org->id, 'course_id' => $this->theirs->id, 'user_id' => $this->otherTeacher->id, 'title' => 'Theirs', 'body' => 'x']);
        $this->delete(route('admin.announcements.destroy', $theirs))->assertForbidden();
        $this->get(route('admin.announcements.index'))->assertOk()->assertDontSee('Theirs');
    }

    public function test_admin_can_post_organization_wide_announcement(): void
    {
        $this->actingAs($this->admin)->post(route('admin.announcements.store'), ['title' => 'Holiday Friday', 'body' => 'School is closed.'])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('announcements', ['title' => 'Holiday Friday', 'course_id' => null]);
        $this->actingAs($this->student)->get(route('student.announcements'))->assertSee('Holiday Friday');

        $other = Organization::create(['name' => 'Other School', 'status' => 'active']);
        $this->actingAs($this->makeUser('student', $other))->get(route('student.announcements'))->assertDontSee('Holiday Friday');
    }

    /* ---------- 6.4 Messages ---------- */

    public function test_teacher_messages_enrolled_student_and_student_replies(): void
    {
        $this->enroll($this->student, $this->mine);

        $this->actingAs($this->teacher)->post(route('messages.store'), [
            'to' => (string) $this->student->id,
            'course_id' => $this->mine->id,
            'subject' => 'Your progress',
            'body' => 'Great work on chapter 1!',
        ])->assertRedirect();

        $conversation = Conversation::firstOrFail();
        $this->assertSame($this->mine->id, $conversation->course_id);
        $this->assertSame(1, $this->student->unreadConversationsCount());

        $this->actingAs($this->student)->get(route('messages.index'))->assertOk()->assertSee('Your progress');
        $this->actingAs($this->student)->get(route('messages.show', $conversation))->assertOk()->assertSee('Great work on chapter 1!');
        $this->assertSame(0, $this->student->fresh()->unreadConversationsCount());

        $this->actingAs($this->student)->post(route('messages.reply', $conversation), ['body' => 'Thank you!'])->assertRedirect();
        $this->assertSame(1, $this->teacher->unreadConversationsCount());
        $this->assertSame(2, Message::count());

        // A third person can't open it.
        $this->actingAs($this->otherTeacher)->get(route('messages.show', $conversation))->assertNotFound();
        $this->actingAs($this->otherTeacher)->post(route('messages.reply', $conversation), ['body' => 'Hi'])->assertNotFound();
    }

    public function test_messaging_rules(): void
    {
        $otherStudent = $this->makeUser('student', $this->org);
        $this->enroll($otherStudent, $this->theirs);
        $this->enroll($this->student, $this->mine);

        // Teacher → student not in my courses: blocked.
        $this->actingAs($this->teacher)->post(route('messages.store'), ['to' => (string) $otherStudent->id, 'body' => 'Hi'])
            ->assertSessionHasErrors('to');

        // Student → own teacher: allowed. Student → another student or another teacher: blocked.
        $this->actingAs($this->student)->post(route('messages.store'), ['to' => (string) $this->teacher->id, 'body' => 'Question about lesson 2'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->student)->post(route('messages.store'), ['to' => (string) $otherStudent->id, 'body' => 'Hey'])
            ->assertSessionHasErrors('to');
        $this->actingAs($this->student)->post(route('messages.store'), ['to' => (string) $this->otherTeacher->id, 'body' => 'Hey'])
            ->assertSessionHasErrors('to');

        // Student → org admin: allowed.
        $this->actingAs($this->student)->post(route('messages.store'), ['to' => (string) $this->admin->id, 'body' => 'Billing question'])
            ->assertSessionHasNoErrors();

        // Nobody can message someone in another organization.
        $foreign = $this->makeUser('student', Organization::create(['name' => 'Elsewhere', 'status' => 'active']));
        $this->actingAs($this->admin)->post(route('messages.store'), ['to' => (string) $foreign->id, 'body' => 'Hi'])
            ->assertSessionHasErrors('to');

        // Repeat messages reuse the same conversation.
        $this->actingAs($this->student)->post(route('messages.store'), ['to' => (string) $this->teacher->id, 'body' => 'One more thing']);
        $this->assertSame(2, Conversation::count());
    }

    public function test_message_all_students_of_a_course(): void
    {
        $second = $this->makeUser('student', $this->org);
        $dropped = $this->makeUser('student', $this->org);
        $this->enroll($this->student, $this->mine);
        $this->enroll($second, $this->mine);
        $this->enroll($dropped, $this->mine, ['status' => 'dropped']);

        $this->actingAs($this->teacher)->post(route('messages.store'), ['to' => 'all', 'course_id' => $this->theirs->id, 'body' => 'Hi all'])
            ->assertSessionHasErrors('to');

        $this->actingAs($this->teacher)->post(route('messages.store'), ['to' => 'all', 'course_id' => $this->mine->id, 'subject' => 'Welcome', 'body' => 'Hi all'])
            ->assertRedirect(route('messages.index'))
            ->assertSessionHas('success');

        $this->assertSame(2, Conversation::count());
        $this->assertSame(1, $this->student->unreadConversationsCount());
        $this->assertSame(1, $second->unreadConversationsCount());
        $this->assertSame(0, $dropped->unreadConversationsCount());
    }

    public function test_message_pages_render_for_every_role(): void
    {
        $this->enroll($this->student, $this->mine);

        foreach ([$this->admin, $this->teacher, $this->student] as $user) {
            $this->actingAs($user)->get(route('messages.index'))->assertOk();
            $this->actingAs($user)->get(route('messages.create'))->assertOk();
        }

        $this->actingAs($this->teacher)->get(route('messages.create', ['to' => $this->student->id, 'course' => $this->mine->id]))
            ->assertOk()->assertSee($this->student->name);
        $this->actingAs($this->teacher)->get(route('admin.announcements.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.announcements.index'))->assertOk();
        $this->actingAs($this->student)->get(route('admin.announcements.index'))->assertRedirect();
    }
}
