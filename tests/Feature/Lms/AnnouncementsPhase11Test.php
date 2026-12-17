<?php

namespace Tests\Feature\Lms;

use App\Mail\AnnouncementMail;
use App\Models\Announcement;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AnnouncementsPhase11Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $course;
    protected User $other;      // student not in the course
    protected User $teacher2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
        $this->course = $this->makeCourse(['title' => 'Python']);
        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $this->course->id, 'status' => 'active', 'enrolled_at' => now()]);
        $this->other = $this->makeUser('student', $this->org);
        $this->teacher2 = $this->makeUser('teacher', $this->org);
    }

    private function announce(User $as, array $data)
    {
        return $this->actingAs($as)->post(route('admin.announcements.store'), $data + ['title' => 'Hello', 'body' => 'Message body']);
    }

    private function inboxTitles(User $user): array
    {
        return $this->actingAs($user)->get(route('announcements.inbox'))->assertOk()
            ->viewData('announcements')->getCollection()->pluck('title')->all();
    }

    /* ---------- Target audience ---------- */

    public function test_admin_targets_each_audience_and_the_right_people_see_it(): void
    {
        $this->announce($this->admin, ['audience' => 'everyone', 'title' => 'To everyone'])->assertSessionHasNoErrors();
        $this->announce($this->admin, ['audience' => 'students', 'title' => 'To students'])->assertSessionHasNoErrors();
        $this->announce($this->admin, ['audience' => 'teachers', 'title' => 'To teachers'])->assertSessionHasNoErrors();
        $this->announce($this->admin, ['audience' => 'staff', 'title' => 'To staff'])->assertSessionHasNoErrors();
        $this->announce($this->admin, ['audience' => 'course', 'course_id' => $this->course->id, 'title' => 'To Python'])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['To everyone', 'To students', 'To Python'], $this->inboxTitles($this->student));
        $this->assertEqualsCanonicalizing(['To everyone', 'To students'], $this->inboxTitles($this->other));
        $this->assertEqualsCanonicalizing(['To everyone', 'To teachers', 'To staff'], $this->inboxTitles($this->teacher));
        $this->assertEqualsCanonicalizing(['To everyone', 'To staff'], $this->inboxTitles($this->admin));

        // Recipient counts stored at posting: 1 admin + 2 teachers + 2 students.
        $this->assertSame(5, Announcement::where('title', 'To everyone')->value('recipients_count'));
        $this->assertSame(2, Announcement::where('title', 'To students')->value('recipients_count'));
        $this->assertSame(2, Announcement::where('title', 'To teachers')->value('recipients_count'));
        $this->assertSame(3, Announcement::where('title', 'To staff')->value('recipients_count'));
        $this->assertSame(1, Announcement::where('title', 'To Python')->value('recipients_count'));

        // Other organizations never see it.
        $outsider = $this->makeUser('student', Organization::create(['name' => 'Elsewhere', 'status' => 'active']));
        $this->assertSame([], $this->inboxTitles($outsider));
    }

    public function test_old_form_fields_still_work(): void
    {
        // No audience: course_id → course; nothing → all students (as before Phase 11).
        $this->announce($this->admin, ['course_id' => $this->course->id, 'title' => 'Course one']);
        $this->announce($this->admin, ['title' => 'Org wide']);
        $this->assertSame('course', Announcement::where('title', 'Course one')->value('audience'));
        $this->assertSame('students', Announcement::where('title', 'Org wide')->value('audience'));
    }

    public function test_teachers_can_only_target_their_own_courses(): void
    {
        $theirs = $this->makeCourse(['title' => 'Not mine'], null, $this->teacher2);

        $this->announce($this->teacher, ['audience' => 'everyone'])->assertSessionHasErrors('audience');
        $this->announce($this->teacher, ['audience' => 'students'])->assertSessionHasErrors('audience');
        $this->announce($this->teacher, ['audience' => 'course'])->assertSessionHasErrors('course_id');
        $this->announce($this->teacher, ['audience' => 'course', 'course_id' => $theirs->id])->assertSessionHasErrors('course_id');
        $this->announce($this->teacher, ['audience' => 'course', 'course_id' => $this->course->id])->assertSessionHasNoErrors();

        $this->assertSame(1, Announcement::count());
        $this->actingAs($this->teacher)->get(route('admin.announcements.create'))->assertOk()->assertDontSee('All teachers');
        $this->actingAs($this->admin)->get(route('admin.announcements.create'))->assertOk()->assertSee('All teachers')->assertSee('Staff (teachers and admins)');
    }

    public function test_email_goes_to_the_audience(): void
    {
        Mail::fake();
        $this->announce($this->admin, ['audience' => 'teachers', 'send_email' => 1])->assertSessionHas('success');

        Mail::assertSent(AnnouncementMail::class, 2);
        Mail::assertSent(AnnouncementMail::class, fn ($m) => $m->hasTo($this->teacher->email));
        Mail::assertNotSent(AnnouncementMail::class, fn ($m) => $m->hasTo($this->student->email));
        $this->assertSame(2, Announcement::first()->emailed_count);
    }

    /* ---------- Read tracking ---------- */

    public function test_reads_are_tracked_and_shown(): void
    {
        $this->announce($this->admin, ['audience' => 'students', 'title' => 'Exam week']);
        $a = Announcement::first();

        // Dashboard shows it as new without marking it read.
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertSee('Exam week')->assertSee('1 new')->assertViewHas('unreadAnnouncements', 1);
        $this->assertSame(['read' => 0, 'total' => 2, 'percent' => 0], $a->readStats());

        // Opening the inbox marks it read (first visit highlights it as new).
        $this->actingAs($this->student)->get(route('announcements.inbox'))->assertViewHas('unreadIds', [$a->id]);
        $this->actingAs($this->student)->get(route('announcements.inbox'))->assertViewHas('unreadIds', []);
        $this->assertSame(['read' => 1, 'total' => 2, 'percent' => 50], $a->readStats());
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertViewHas('unreadAnnouncements', 0);

        // The author's own read doesn't count (not a recipient); detail page lists who has / hasn't seen it.
        $this->actingAs($this->admin)->get(route('admin.announcements.show', $a))->assertOk()
            ->assertSee($this->student->name)->assertSee($this->other->name)->assertSee('Not seen yet (1)', false);
        $this->actingAs($this->admin)->get(route('admin.announcements.index'))->assertSee('1/2');
    }

    /* ---------- History ---------- */

    public function test_history_end_and_restore_and_expiry(): void
    {
        $this->announce($this->admin, ['audience' => 'students', 'title' => 'Current news']);
        $this->announce($this->admin, ['audience' => 'students', 'title' => 'Holiday notice', 'expires_at' => now()->addDays(2)->format('Y-m-d\TH:i')]);
        $holiday = Announcement::where('title', 'Holiday notice')->first();

        // A date in the past is rejected.
        $this->announce($this->admin, ['audience' => 'students', 'expires_at' => now()->subDay()->format('Y-m-d\TH:i')])->assertSessionHasErrors('expires_at');

        $this->travel(3)->days();

        $this->assertSame(['Current news'], $this->inboxTitles($this->student));
        $past = $this->actingAs($this->student)->get(route('announcements.inbox', ['past' => 1]))->viewData('announcements')->getCollection()->pluck('title')->all();
        $this->assertSame(['Holiday notice'], $past);
        $this->assertNotContains('Holiday notice', $this->actingAs($this->student)->get(route('student.dashboard'))->viewData('announcements')->pluck('title')->all());

        $index = fn (string $status) => $this->actingAs($this->admin)->get(route('admin.announcements.index', ['status' => $status]))->viewData('announcements')->getCollection()->pluck('title')->all();
        $this->assertSame(['Current news'], $index('active'));
        $this->assertSame(['Holiday notice'], $index('expired'));
        $this->assertCount(2, $index('all'));

        // End now → history; show again → active.
        $current = Announcement::where('title', 'Current news')->first();
        $this->actingAs($this->admin)->post(route('admin.announcements.expire', $current))->assertSessionHas('success');
        $this->assertTrue($current->fresh()->isExpired());
        $this->actingAs($this->admin)->post(route('admin.announcements.expire', $current));
        $this->assertFalse($current->fresh()->isExpired());

        $this->actingAs($this->admin)->post(route('admin.announcements.expire', $holiday));
        $this->assertNull($holiday->fresh()->expires_at);
    }

    public function test_history_filters(): void
    {
        $this->announce($this->admin, ['audience' => 'teachers', 'title' => 'Staff meeting']);
        $this->announce($this->teacher, ['audience' => 'course', 'course_id' => $this->course->id, 'title' => 'Python quiz Friday', 'body' => 'Bring a laptop']);

        $titles = fn (array $q) => $this->actingAs($this->admin)->get(route('admin.announcements.index', $q))->viewData('announcements')->getCollection()->pluck('title')->all();
        $this->assertSame(['Staff meeting'], $titles(['audience' => 'teachers']));
        $this->assertSame(['Python quiz Friday'], $titles(['course' => $this->course->id]));
        $this->assertSame(['Python quiz Friday'], $titles(['author' => $this->teacher->id]));
        $this->assertSame(['Python quiz Friday'], $titles(['q' => 'laptop']));

        // Teacher history only shows their own / their courses'.
        $this->assertSame(['Python quiz Friday'], $this->actingAs($this->teacher)->get(route('admin.announcements.index'))->viewData('announcements')->getCollection()->pluck('title')->all());
    }

    public function test_edit_and_delete_permissions(): void
    {
        $this->announce($this->teacher, ['audience' => 'course', 'course_id' => $this->course->id, 'title' => 'Teacher post']);
        $this->announce($this->admin, ['audience' => 'staff', 'title' => 'Admin post']);
        $teacherPost = Announcement::where('title', 'Teacher post')->first();
        $adminPost = Announcement::where('title', 'Admin post')->first();

        // Teacher edits own post.
        $this->actingAs($this->teacher)->get(route('admin.announcements.edit', $teacherPost))->assertOk();
        $this->actingAs($this->teacher)->put(route('admin.announcements.update', $teacherPost), [
            'audience' => 'course', 'course_id' => $this->course->id, 'title' => 'Teacher post (updated)', 'body' => 'New text', 'is_pinned' => 1,
        ])->assertRedirect(route('admin.announcements.show', $teacherPost));
        $this->assertSame('Teacher post (updated)', $teacherPost->fresh()->title);
        $this->assertTrue($teacherPost->fresh()->is_pinned);

        // Teacher can't touch the admin's post or another teacher's.
        $this->actingAs($this->teacher)->get(route('admin.announcements.show', $adminPost))->assertForbidden();
        $this->actingAs($this->teacher)->delete(route('admin.announcements.destroy', $adminPost))->assertForbidden();
        $this->actingAs($this->teacher2)->get(route('admin.announcements.edit', $teacherPost))->assertForbidden();

        // Admin can edit anything, including changing the audience.
        $this->actingAs($this->admin)->put(route('admin.announcements.update', $teacherPost), [
            'audience' => 'everyone', 'title' => 'For everyone now', 'body' => 'x',
        ])->assertSessionHasNoErrors();
        $this->assertSame('everyone', $teacherPost->fresh()->audience);
        $this->assertNull($teacherPost->fresh()->course_id);
        $this->assertSame(5, $teacherPost->fresh()->recipients_count);

        $this->actingAs($this->admin)->delete(route('admin.announcements.destroy', $teacherPost))->assertRedirect(route('admin.announcements.index'));
        $this->assertNull($teacherPost->fresh());

        // Students can't manage at all.
        $this->actingAs($this->student)->get(route('admin.announcements.index'))->assertRedirect();
    }

    public function test_inbox_and_dashboards_for_each_role(): void
    {
        $this->announce($this->admin, ['audience' => 'everyone', 'title' => 'Welcome back', 'is_pinned' => 1]);

        foreach ([$this->admin, $this->teacher, $this->student] as $user) {
            $this->actingAs($user)->get(route('announcements.inbox'))->assertOk()->assertSee('Welcome back');
        }
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertSee('Welcome back');
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('Welcome back');
        $this->actingAs($this->student)->get(route('student.announcements'))->assertOk()->assertSee('Welcome back');
        // Course page = that course's announcements only.
        $this->assertSame([], $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->viewData('announcements')->pluck('title')->all());
    }
}
