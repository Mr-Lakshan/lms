<?php

namespace Tests\Feature\Lms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\LiveClassAttendance;
use App\Models\Media;
use App\Models\PointTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LiveClassesPhase13Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $course;
    protected User $classmate;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow(Carbon::parse('2026-12-18 09:00:00'));
        $this->setUpOrganization();
        $this->course = $this->makeCourse(['title' => 'Biology']);
        $this->classmate = $this->makeUser('student', $this->org);
        foreach ([$this->student, $this->classmate] as $s) {
            Enrollment::create(['user_id' => $s->id, 'course_id' => $this->course->id, 'status' => 'active', 'enrolled_at' => now()]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function schedule(array $data = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->teacher)->post(route('admin.live-classes.store'), $data + [
            'course_id' => $this->course->id, 'title' => 'Cells Q&A', 'join_url' => 'https://us02web.zoom.us/j/81234567890?pwd=abc',
            'meeting_code' => 'ID 812 3456 7890', 'starts_at' => '2026-12-18T11:00', 'duration_minutes' => 60,
        ]);
    }

    private function types(User $user): array
    {
        return $user->fresh()->notifications()->get()->pluck('data.type')->sort()->values()->all();
    }

    /* ---------- Scheduling ---------- */

    public function test_teacher_schedules_and_students_are_notified(): void
    {
        $this->schedule()->assertRedirect()->assertSessionHasNoErrors();
        $class = LiveClass::firstOrFail();

        $this->assertSame('zoom', $class->platform);
        $this->assertSame('2026-12-18 11:00:00', $class->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame(['live_class'], $this->types($this->student));
        $this->assertSame(['live_class'], $this->types($this->classmate));
        $this->assertSame([], $this->types($this->teacher));
        Mail::assertSent(\App\Mail\NotificationMail::class, fn ($m) => $m->hasTo($this->student->email));

        $this->actingAs($this->teacher)->get(route('admin.live-classes.index'))->assertOk()->assertSee('Cells Q&amp;A', false)->assertSee('Upcoming');
        $this->actingAs($this->student)->get(route('student.live-classes.index'))->assertOk()->assertSee('Cells Q&amp;A', false)->assertSee('Add to calendar');
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertSee('Cells Q&amp;A', false);
        $this->actingAs($this->student)->get(route('student.courses.show', $this->course))->assertOk()->assertSee('Next live class');

        // Platform detection
        $this->assertSame('google_meet', LiveClass::detectPlatform('https://meet.google.com/abc-defg-hij'));
        $this->assertSame('teams', LiveClass::detectPlatform('https://teams.microsoft.com/l/meetup-join/xyz'));
        $this->assertSame('other', LiveClass::detectPlatform('https://whereby.com/room'));
    }

    public function test_validation_and_course_permissions(): void
    {
        $this->schedule(['join_url' => 'zoom meeting', 'starts_at' => '2026-12-01T10:00', 'duration_minutes' => 1000, 'title' => ''])
            ->assertSessionHasErrors(['join_url', 'starts_at', 'duration_minutes', 'title']);

        $other = $this->makeCourse(['title' => 'Not mine', 'teacher_id' => $this->makeUser('teacher', $this->org)->id]);
        $this->schedule(['course_id' => $other->id])->assertSessionHasErrors('course_id');
        $this->schedule(['course_id' => $other->id], $this->admin)->assertSessionHasNoErrors(); // admins: any course

        $foreign = LiveClass::where('course_id', $other->id)->first();
        $this->actingAs($this->teacher)->get(route('admin.live-classes.show', $foreign))->assertForbidden();
        $this->actingAs($this->student)->get(route('student.live-classes.show', $foreign))->assertForbidden();
        $this->actingAs($this->student)->get(route('admin.live-classes.index'))->assertRedirect();
    }

    public function test_edit_cancel_restore_and_reminders(): void
    {
        $this->schedule();
        $class = LiveClass::firstOrFail();
        $this->student->notifications()->delete();

        // Reminder an hour before, once.
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:05'));
        $this->artisan('lms:live-class-reminders')->expectsOutputToContain('Sent 2 reminder')->assertSuccessful();
        $this->artisan('lms:live-class-reminders')->expectsOutputToContain('Sent 0 reminder')->assertSuccessful();
        $this->assertSame(['live_class_reminder'], $this->types($this->student));

        // Moving it notifies and re-arms the reminder.
        $this->actingAs($this->teacher)->put(route('admin.live-classes.update', $class), [
            'course_id' => $this->course->id, 'title' => 'Cells Q&A', 'join_url' => 'https://meet.google.com/abc-defg-hij',
            'starts_at' => '2026-12-19T11:00', 'duration_minutes' => 90,
        ])->assertSessionHasNoErrors();
        $class->refresh();
        $this->assertSame('google_meet', $class->platform);
        $this->assertNull($class->reminder_sent_at);
        $this->assertContains('live_class', $this->types($this->student));

        // Title-only edits don't notify.
        $before = $this->student->fresh()->notifications()->count();
        $this->actingAs($this->teacher)->put(route('admin.live-classes.update', $class), [
            'course_id' => $this->course->id, 'title' => 'Cells Q&A (bring questions)', 'join_url' => 'https://meet.google.com/abc-defg-hij',
            'starts_at' => '2026-12-19T11:00', 'duration_minutes' => 90,
        ]);
        $this->assertSame($before, $this->student->fresh()->notifications()->count());

        $this->actingAs($this->teacher)->post(route('admin.live-classes.cancel', $class))->assertRedirect();
        $this->assertTrue($class->fresh()->isCancelled());
        $this->assertTrue($this->student->fresh()->notifications()->get()->contains(fn ($n) => str_contains($n->data['title'], 'cancelled')));
        $this->actingAs($this->student)->post(route('student.live-classes.join', $class))->assertRedirect(route('student.live-classes.show', $class))->assertSessionHas('error');

        $this->actingAs($this->teacher)->post(route('admin.live-classes.cancel', $class));
        $this->assertFalse($class->fresh()->isCancelled());
    }

    /* ---------- Joining & attendance ---------- */

    public function test_join_window_and_automatic_attendance(): void
    {
        $this->schedule();
        $class = LiveClass::firstOrFail();

        // Too early: 30 minutes before.
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:30'));
        $this->actingAs($this->student)->post(route('student.live-classes.join', $class))->assertRedirect(route('student.live-classes.show', $class));
        $this->assertSame(0, LiveClassAttendance::count());

        // 10 minutes before → present, sent to Zoom.
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:50'));
        $this->actingAs($this->student)->post(route('student.live-classes.join', $class))->assertRedirect('https://us02web.zoom.us/j/81234567890?pwd=abc');
        // 20 minutes after the start → late.
        Carbon::setTestNow(Carbon::parse('2026-12-18 11:20'));
        $this->actingAs($this->classmate)->post(route('student.live-classes.join', $class))->assertRedirect();
        $this->actingAs($this->student)->post(route('student.live-classes.join', $class)); // rejoin

        $rows = LiveClassAttendance::get()->keyBy('user_id');
        $this->assertSame('present', $rows[$this->student->id]->status);
        $this->assertSame(2, $rows[$this->student->id]->join_count);
        $this->assertSame('late', $rows[$this->classmate->id]->status);
        $this->assertSame(10, (int) PointTransaction::where('user_id', $this->student->id)->where('action', 'live_class_attended')->sum('points'));

        // After the end, no joining.
        Carbon::setTestNow(Carbon::parse('2026-12-18 12:01'));
        $this->actingAs($this->student)->post(route('student.live-classes.join', $class))->assertSessionHas('error', 'This class has ended.');
        $this->actingAs($this->student)->get(route('student.live-classes.show', $class))->assertOk()->assertSee('Your attendance: Present');
    }

    public function test_teacher_marks_attendance_and_exports(): void
    {
        $this->schedule();
        $class = LiveClass::firstOrFail();
        Carbon::setTestNow(Carbon::parse('2026-12-18 11:02'));
        $this->actingAs($this->student)->post(route('student.live-classes.join', $class));
        Carbon::setTestNow(Carbon::parse('2026-12-18 12:30'));

        $outsider = $this->makeUser('student', $this->org);
        $this->actingAs($this->teacher)->put(route('admin.live-classes.attendance.update', $class), [
            'status' => [$this->student->id => 'absent', $outsider->id => 'present'],
            'note' => [$this->student->id => 'Left after 5 minutes'],
        ])->assertSessionHas('success');

        $this->assertSame('absent', LiveClassAttendance::where('user_id', $this->student->id)->value('status'));
        $this->assertSame(0, LiveClassAttendance::where('user_id', $outsider->id)->count()); // not enrolled: ignored
        $this->assertSame(0, (int) $this->student->fresh()->points); // points taken back

        $this->actingAs($this->teacher)->post(route('admin.live-classes.attendance.absent', $class))->assertSessionHas('success', 'Marked 1 student absent.');
        $this->assertSame('absent', LiveClassAttendance::where('user_id', $this->classmate->id)->value('status'));

        $this->actingAs($this->teacher)->put(route('admin.live-classes.attendance.update', $class), ['status' => [$this->classmate->id => 'excused']]);
        $this->actingAs($this->teacher)->put(route('admin.live-classes.attendance.update', $class), ['status' => [$this->classmate->id => 'bogus']])->assertSessionHasErrors();

        $page = $this->actingAs($this->teacher)->get(route('admin.live-classes.show', $class))->assertOk();
        $page->assertSee('1 absent')->assertSee('1 excused')->assertSee('0% attended');

        $csv = $this->actingAs($this->teacher)->get(route('admin.live-classes.attendance.export', $class))->assertOk()->streamedContent();
        $this->assertStringContainsString('Left after 5 minutes', $csv);
        $this->assertStringContainsString('Excused', $csv);
    }

    /* ---------- Recordings & calendar ---------- */

    public function test_recording_upload_link_and_calendar(): void
    {
        Storage::fake('public');
        $this->schedule();
        $class = LiveClass::firstOrFail();
        $this->student->notifications()->delete();

        $this->actingAs($this->teacher)->post(route('admin.live-classes.recording.store', $class), [])->assertSessionHasErrors('recording_file');
        $this->actingAs($this->teacher)->post(route('admin.live-classes.recording.store', $class), [
            'recording_file' => UploadedFile::fake()->create('class.mp4', 2048, 'video/mp4'),
        ])->assertSessionHasNoErrors();
        $class->refresh();
        Storage::disk('public')->assertExists($class->recording_path);
        $this->assertSame(1, Media::where('collection', 'live_recording')->count());
        $this->assertTrue($this->student->fresh()->notifications()->get()->contains(fn ($n) => str_contains($n->data['title'], 'Recording available')));

        // Replace with a link: the old file is deleted, no second notification.
        $old = $class->recording_path;
        $this->actingAs($this->teacher)->post(route('admin.live-classes.recording.store', $class), ['recording_url' => 'https://drive.google.com/file/d/xyz/view']);
        Storage::disk('public')->assertMissing($old);
        $this->assertSame(1, $this->student->fresh()->notifications()->count());
        Carbon::setTestNow(Carbon::parse('2026-12-18 13:00'));
        $this->actingAs($this->student)->get(route('student.live-classes.show', $class))->assertOk()->assertSee('Watch the recording')->assertSee('drive.google.com');

        $this->actingAs($this->teacher)->delete(route('admin.live-classes.recording.destroy', $class));
        $this->assertFalse($class->fresh()->hasRecording());

        // Calendar file
        $ics = $this->actingAs($this->student)->get(route('live-classes.calendar', $class))->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString('DTSTART:20261218T110000Z', $ics);
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('SUMMARY:Cells Q&A (Biology)', $ics);
        $this->actingAs($this->makeUser('student', $this->org))->get(route('live-classes.calendar', $class))->assertForbidden();

        $this->actingAs($this->teacher)->delete(route('admin.live-classes.destroy', $class))->assertRedirect(route('admin.live-classes.index'));
        $this->assertSame(0, LiveClass::count());
    }

    public function test_times_follow_the_viewer_timezone(): void
    {
        $this->org->forceFill(['timezone' => 'Asia/Kolkata'])->save();
        $this->teacher->unsetRelation('organization');
        $this->schedule(['starts_at' => '2026-12-18T16:30'])->assertSessionHasNoErrors(); // 16:30 IST
        $this->assertSame('2026-12-18 11:00:00', LiveClass::first()->starts_at->format('Y-m-d H:i:s')); // stored UTC
        $this->actingAs($this->teacher->fresh())->get(route('admin.live-classes.edit', LiveClass::first()))->assertOk()->assertSee('value="2026-12-18T16:30"', false);
    }

    public function test_pages_for_each_role(): void
    {
        $this->schedule();
        $class = LiveClass::firstOrFail();
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertOk()->assertSee(route('admin.live-classes.index'));
        $this->actingAs($this->teacher)->get(route('admin.live-classes.create', ['course' => $this->course->id]))->assertOk()->assertSee('Schedule and notify students');
        $this->actingAs($this->teacher)->get(route('admin.live-classes.show', $class))->assertOk()->assertSee('Attendance')->assertSee($this->classmate->name);
        $this->actingAs($this->admin)->get(route('admin.courses.index'))->assertOk()->assertSee(route('admin.live-classes.index'));
        $this->actingAs($this->admin)->get(route('admin.courses.content', $this->course))->assertOk()->assertSee('Live classes');
        $this->actingAs($this->admin)->get(route('admin.live-classes.index', ['tab' => 'past']))->assertOk();
        $this->actingAs($this->student)->get(route('student.live-classes.show', $class))->assertOk()->assertSee('Join opens');
        $this->actingAs($this->student)->get(route('notifications.preferences'))->assertOk()->assertSee('Live class reminders');
    }
}
