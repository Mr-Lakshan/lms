<?php

namespace Tests\Feature\Lms;

use App\Models\ActivityLog;
use App\Models\Enrollment;
use App\Models\StaffRole;
use App\Models\User;
use App\Security\Totp;
use App\Security\TwoFactor;
use App\Support\StaffPermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityPhase14Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->setUpOrganization();
    }

    /** Turn 2FA on for a user directly; returns the secret. */
    private function enable2fa(User $user): string
    {
        $secret = Totp::generateSecret();
        app(TwoFactor::class)->enable($user, $secret);

        return $secret;
    }

    private function login(User $user, array $extra = [])
    {
        return $this->post('/login', ['email' => $user->email, 'password' => 'password'] + $extra);
    }

    /* ---------- TOTP ---------- */

    public function test_totp_matches_rfc_6238(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
            $this->assertSame($code, Totp::code($secret, Totp::step($time)));
        }
        $this->assertSame(Totp::step(1111111109), Totp::verify($secret, '081 804', 1111111109));
        $this->assertSame(Totp::step(1111111109) - 1, Totp::verify($secret, Totp::code($secret, Totp::step(1111111109) - 1), 1111111109)); // 30 s drift
        $this->assertNull(Totp::verify($secret, Totp::code($secret, Totp::step(1111111109) - 3), 1111111109));
        $this->assertNull(Totp::verify($secret, 'abc123'));
        $this->assertStringStartsWith('otpauth://totp/Demo%20School:a%40b.com?secret=' . $secret . '&issuer=Demo%20School', Totp::uri($secret, 'a@b.com', 'Demo School'));
    }

    /* ---------- Setting up 2FA ---------- */

    public function test_user_sets_up_two_factor_from_profile(): void
    {
        $this->actingAs($this->student)->get(route('student.profile'))->assertOk()->assertSee('Two-factor sign-in')->assertSee(route('two-factor.show'));

        $page = $this->actingAs($this->student)->get(route('two-factor.show'))->assertOk()->assertSee('Scan this QR code')->assertSee('build/assets/two-factor-', false);
        $secret = session('2fa.setup_secret');
        $this->assertNotEmpty($secret);
        $page->assertSee('otpauth://totp/', false);

        // Wrong code / wrong password
        $this->actingAs($this->student)->post(route('two-factor.enable'), ['code' => '000000', 'password' => 'password'])->assertSessionHasErrors('code');
        $this->actingAs($this->student)->post(route('two-factor.enable'), ['code' => Totp::code($secret, Totp::step()), 'password' => 'nope'])->assertSessionHasErrors('password');
        $this->assertNull($this->student->fresh()->two_factor_confirmed_at);

        $this->actingAs($this->student)->post(route('two-factor.enable'), ['code' => Totp::code($secret, Totp::step()), 'password' => 'password'])
            ->assertRedirect(route('two-factor.show'))->assertSessionHas('2fa.recovery_codes');
        $user = $this->student->fresh();
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertStringNotContainsString($secret, (string) $user->getRawOriginal('two_factor_secret')); // encrypted
        $this->assertCount(8, $user->two_factor_recovery_codes);
        $this->assertSame(1, ActivityLog::where('action', 'security.2fa_enabled')->where('user_id', $user->id)->count());

        // Recovery codes are shown once.
        $this->actingAs($user)->get(route('two-factor.show'))->assertOk()->assertSee('Save your recovery codes')->assertSee('8 recovery codes left');
        $this->actingAs($user)->get(route('two-factor.show'))->assertOk()->assertDontSee('Save your recovery codes');

        // Turning it off needs the password.
        $this->actingAs($user)->delete(route('two-factor.disable'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->actingAs($user)->delete(route('two-factor.disable'), ['password' => 'password'])->assertRedirect(route('two-factor.show'));
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    /* ---------- Signing in with 2FA ---------- */

    public function test_sign_in_with_app_code_recovery_code_and_email_code(): void
    {
        $secret = $this->enable2fa($this->teacher);
        $codes = app(TwoFactor::class)->regenerateRecoveryCodes($this->teacher->fresh());

        // Password alone doesn't sign in.
        $this->login($this->teacher)->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();
        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('Two-factor sign-in')->assertSee('Email me a code');

        // Wrong code, then the right one.
        $this->post(route('two-factor.challenge'), ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $code = Totp::code($secret, Totp::step());
        $this->post(route('two-factor.challenge'), ['code' => $code])->assertRedirect();
        $this->assertAuthenticatedAs($this->teacher->fresh());
        $this->assertSame(['security.2fa_failed', 'auth.login'], ActivityLog::where('user_id', $this->teacher->id)->whereIn('action', ['security.2fa_failed', 'auth.login'])->orderBy('id')->pluck('action')->all());

        // The same code can't be used twice.
        $this->post('/logout');
        $this->login($this->teacher);
        $this->post(route('two-factor.challenge'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();

        // Recovery code: works once.
        $this->post(route('two-factor.challenge'), ['recovery_code' => strtoupper($codes[0])])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertCount(7, $this->teacher->fresh()->two_factor_recovery_codes);
        $this->post('/logout');
        $this->login($this->teacher);
        $this->post(route('two-factor.challenge'), ['recovery_code' => $codes[0]])->assertSessionHasErrors('recovery_code');

        // Email code
        $this->post(route('two-factor.email'))->assertSessionHas('status');
        $mailed = null;
        Mail::assertSent(\App\Mail\TwoFactorCodeMail::class, function ($mail) use (&$mailed) {
            $mailed = $mail->code;

            return $mail->hasTo($this->teacher->email);
        });
        $this->post(route('two-factor.email'))->assertSessionHas('status', fn ($s) => str_contains($s, 'just sent')); // once a minute
        $this->post(route('two-factor.challenge'), ['code' => $mailed])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_too_many_wrong_codes_and_expired_challenge(): void
    {
        $this->enable2fa($this->teacher);
        $this->login($this->teacher);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.challenge'), ['code' => '000000']);
        }
        $this->post(route('two-factor.challenge'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertStringContainsString('Too many tries', session('errors')->first('code'));

        $this->travel(11)->minutes();
        $this->get(route('two-factor.challenge'))->assertRedirect(route('login'));
        $this->travelBack();

        // Without a pending sign-in there's nothing to answer.
        $this->flushSession();
        $this->post(route('two-factor.challenge'), ['code' => '000000'])->assertRedirect(route('login'));
    }

    public function test_trusted_device_skips_the_code_until_2fa_is_reset(): void
    {
        $secret = $this->enable2fa($this->teacher);
        $this->login($this->teacher);
        $response = $this->post(route('two-factor.challenge'), ['code' => Totp::code($secret, Totp::step()), 'trust_device' => 1]);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === TwoFactor::DEVICE_COOKIE);
        $this->assertNotNull($cookie);
        $this->post('/logout');

        // (the response cookie is already encrypted by the EncryptCookies middleware)
        $this->withUnencryptedCookie(TwoFactor::DEVICE_COOKIE, $cookie->getValue())->post('/login', ['email' => $this->teacher->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->teacher->fresh());
        $this->post('/logout');

        // Admin resets it (lost phone); then on again: the old trusted cookie no longer works.
        $this->actingAs($this->admin)->post(route('admin.users.two-factor.reset', $this->teacher))->assertSessionHas('success');
        $this->assertNull($this->teacher->fresh()->two_factor_confirmed_at);
        $this->assertSame(1, ActivityLog::where('action', 'security.2fa_reset')->where('user_id', $this->admin->id)->count());
        $this->post('/logout');
        $this->enable2fa($this->teacher->fresh());
        $this->withUnencryptedCookie(TwoFactor::DEVICE_COOKIE, $cookie->getValue())->post('/login', ['email' => $this->teacher->email, 'password' => 'password'])->assertRedirect(route('two-factor.challenge'));
        $this->assertGuest();

        // Admins can't reset their own or other organizations' users.
        $this->actingAs($this->admin)->post(route('admin.users.two-factor.reset', $this->admin))->assertForbidden();
        $other = $this->makeUser('teacher', \App\Models\Organization::create(['name' => 'Other', 'status' => 'active']));
        $this->actingAs($this->admin)->post(route('admin.users.two-factor.reset', $other))->assertForbidden();
    }

    public function test_organization_can_require_two_factor(): void
    {
        // The admin must have it on first.
        $this->actingAs($this->admin)->put(route('admin.security.update'), ['two_factor_policy' => 'staff'])->assertSessionHasErrors('two_factor_policy');
        $this->enable2fa($this->admin);
        $this->actingAs($this->admin->fresh())->put(route('admin.security.update'), ['two_factor_policy' => 'staff'])->assertSessionHasNoErrors();
        $this->assertSame('staff', $this->org->fresh()->two_factor_policy);
        $this->actingAs($this->admin->fresh())->get(route('admin.security.edit'))->assertOk()->assertSee('1 <span class="text-sm font-normal text-gray-500">of 1</span>', false);

        // Teachers are sent to set it up; students aren't affected.
        $teacher = $this->teacher->fresh();
        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertRedirect(route('two-factor.show'));
        $this->actingAs($teacher)->get(route('two-factor.show'))->assertOk()->assertSee('Your organization requires two-factor sign-in');
        $this->actingAs($teacher)->getJson(route('notifications.index'))->assertForbidden();
        $this->actingAs($this->student->fresh())->get(route('student.dashboard'))->assertOk();

        // Once set up, they can't turn it off.
        $this->enable2fa($teacher);
        $this->actingAs($teacher->fresh())->get(route('teacher.dashboard'))->assertOk();
        $this->actingAs($teacher->fresh())->delete(route('two-factor.disable'), ['password' => 'password'])->assertSessionHas('error');
        $this->assertNotNull($teacher->fresh()->two_factor_secret);
        $this->assertSame(1, ActivityLog::where('action', 'settings.updated')->where('description', 'like', 'Two-factor policy%')->count());
    }

    /* ---------- Staff roles ---------- */

    public function test_default_teacher_role_matches_old_behaviour_and_can_be_edited(): void
    {
        $course = $this->makeCourse();
        $this->actingAs($this->teacher)->get(route('admin.grading.index'))->assertOk();
        $this->actingAs($this->teacher)->get(route('admin.reports.index'))->assertOk();
        $this->actingAs($this->teacher)->get(route('admin.courses.create'))->assertOk();
        $this->assertFalse($this->teacher->hasPermission('courses.delete'));
        $this->assertTrue($this->admin->hasPermission('courses.manage_all'));

        $this->actingAs($this->admin)->get(route('admin.roles.index'))->assertOk()->assertSee('built-in')->assertSee('Manage all courses');
        $default = StaffRole::where('organization_id', $this->org->id)->where('is_default', true)->firstOrFail();
        $this->assertSame(StaffPermissions::defaults(), $default->permissions);

        // Admin takes grading and reports away from all teachers.
        $this->actingAs($this->admin)->put(route('admin.roles.update', $default), ['name' => 'Renamed', 'permissions' => ['courses.create', 'announcements.send']])->assertSessionHasNoErrors();
        $this->assertSame('Teacher', $default->fresh()->name);
        $teacher = $this->teacher->fresh();
        $this->actingAs($teacher)->get(route('admin.grading.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('admin.reports.course', $course))->assertForbidden();
        $this->actingAs($teacher)->get(route('admin.live-classes.index'))->assertForbidden();
        $nav = $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertOk();
        $nav->assertDontSee(route('admin.grading.index'))->assertDontSee(route('admin.reports.index'));
        $this->assertSame(0, $teacher->pendingGradingCount());
        $this->assertSame(['removed' => ['courses.publish', 'grading', 'reports.view', 'live_classes.manage', 'forum.moderate']],
            ActivityLog::where('action', 'role.updated')->latest('id')->first()->properties);
    }

    public function test_custom_coordinator_role_manages_all_courses_and_enrolls(): void
    {
        $otherTeacher = $this->makeUser('teacher', $this->org);
        $theirs = $this->makeCourse(['title' => 'Their course'], teacher: $otherTeacher);

        $this->actingAs($this->admin)->post(route('admin.roles.store'), ['name' => 'Coordinator', 'permissions' => ['courses.manage_all', 'students.enroll', 'courses.delete', 'grading', 'bogus']])
            ->assertSessionHasErrors('permissions.4');
        $this->actingAs($this->admin)->post(route('admin.roles.store'), ['name' => 'Coordinator', 'permissions' => ['students.enroll', 'courses.manage_all', 'courses.delete', 'grading']])->assertRedirect();
        $role = StaffRole::where('name', 'Coordinator')->firstOrFail();
        $this->assertSame(['courses.delete', 'courses.manage_all', 'students.enroll', 'grading'], $role->permissions); // list order
        $this->actingAs($this->admin)->post(route('admin.roles.store'), ['name' => 'Coordinator'])->assertSessionHasErrors('name');

        // Before: the teacher can't touch the other teacher's course.
        $this->actingAs($this->teacher)->get(route('admin.courses.students', $theirs))->assertForbidden();

        // Assign the role on the user page.
        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->teacher))->assertOk()->assertSee('Staff role')->assertSee('Coordinator');
        $this->actingAs($this->admin)->put(route('admin.users.update', $this->teacher), [
            'name' => $this->teacher->name, 'email' => $this->teacher->email, 'role' => 'teacher', 'staff_role_id' => $role->id, 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $teacher = $this->teacher->fresh();
        $this->assertSame($role->id, $teacher->staff_role_id);
        $this->assertStringContainsString('staff_role_id', ActivityLog::where('action', 'user.updated')->latest('id')->first()->description);

        // After: works on every course, can enroll (but not change prices / amount paid) and delete.
        $this->actingAs($teacher)->get(route('admin.courses.students', $theirs))->assertOk()->assertSee('Enroll Students');
        $this->actingAs($teacher)->post(route('admin.courses.enroll', $theirs), ['user_ids' => [$this->student->id]])->assertSessionHas('success');
        $enrollment = Enrollment::where('user_id', $this->student->id)->where('course_id', $theirs->id)->firstOrFail();
        $this->actingAs($teacher)->patch(route('admin.courses.enrollments.update', [$theirs, $enrollment]), ['amount_paid' => 5])->assertForbidden();
        $this->assertTrue($theirs->fresh()->isManageableBy($teacher));
        $this->assertSame(1, ActivityLog::where('action', 'enrollment.added')->where('user_id', $teacher->id)->count());

        // No longer has the default permissions it wasn't given (reports, announcements).
        $this->actingAs($teacher)->get(route('admin.reports.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('admin.announcements.create'))->assertForbidden();
        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertOk()->assertSee(route('announcements.inbox'));

        // Livewire: delete allowed, create not.
        \Livewire\Livewire::actingAs($teacher)->test(\App\Livewire\CourseList::class)->call('confirmDelete', $theirs->id)->call('deleteCourse');
        $this->assertSoftDeleted('courses', ['id' => $theirs->id]);
        $this->actingAs($teacher)->get(route('admin.courses.create'))->assertForbidden();

        // Another organization's role can't be assigned; deleting the role moves teachers back.
        $foreign = StaffRole::create(['organization_id' => \App\Models\Organization::create(['name' => 'X', 'status' => 'active'])->id, 'name' => 'Foreign', 'permissions' => []]);
        $this->actingAs($this->admin)->put(route('admin.users.update', $teacher), ['name' => $teacher->name, 'email' => $teacher->email, 'role' => 'teacher', 'staff_role_id' => $foreign->id])
            ->assertSessionHasErrors('staff_role_id');
        $this->actingAs($this->admin)->delete(route('admin.roles.destroy', $role))->assertSessionHas('success');
        $this->assertNull($teacher->fresh()->staff_role_id);
        $this->actingAs($this->admin)->delete(route('admin.roles.destroy', StaffPermissions::defaultRole($this->org)))->assertForbidden();
        $this->actingAs($this->teacher->fresh())->get(route('admin.roles.index'))->assertRedirect(); // admins only
    }

    public function test_publish_permission_keeps_new_courses_as_drafts(): void
    {
        $role = StaffRole::create(['organization_id' => $this->org->id, 'name' => 'Junior', 'permissions' => ['courses.create']]);
        $this->teacher->forceFill(['staff_role_id' => $role->id])->save();

        \Livewire\Livewire::actingAs($this->teacher->fresh())->test(\App\Livewire\CreateCourse::class)
            ->set('title', 'Draft only course')->set('description', 'A description that is long enough.')->set('level', 'beginner')->set('status', 'published')
            ->call('save');
        $course = \App\Models\Course::where('title', 'Draft only course')->firstOrFail();
        $this->assertSame('draft', $course->status);
        $this->assertSame(1, ActivityLog::where('action', 'course.created')->where('subject_id', $course->id)->count());

        \Livewire\Livewire::actingAs($this->admin)->test(\App\Livewire\EditCourse::class, ['courseId' => $course->id])->set('status', 'published')->call('update');
        $this->assertSame('published', $course->fresh()->status);
        $this->assertSame('"Draft only course": draft → published', ActivityLog::where('action', 'course.status')->latest('id')->value('description'));
    }

    /* ---------- Activity log ---------- */

    public function test_activity_log_records_and_shows_events(): void
    {
        // Failed and successful sign-ins
        $this->post('/login', ['email' => $this->teacher->email, 'password' => 'wrong']);
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong']);
        $this->login($this->teacher)->assertRedirect();
        $this->post('/logout');
        $this->assertSame(['auth.login_failed', 'auth.login_failed', 'auth.login', 'auth.logout'], ActivityLog::orderBy('id')->pluck('action')->all());
        $failed = ActivityLog::first();
        $this->assertSame($this->org->id, $failed->organization_id);
        $this->assertSame('127.0.0.1', $failed->ip);
        $this->assertNull(ActivityLog::where('description', 'like', '%nobody@example.com%')->value('organization_id'));

        // Settings change: names only, never secret values.
        $this->actingAs($this->admin)->put(route('admin.payments.settings.update'), ['currency' => 'INR', 'payment_gateway' => 'razorpay', 'razorpay_key_id' => 'rzp_test_ABC', 'razorpay_key_secret' => 'top-secret-value', 'tax_rate' => 5]);
        $log = ActivityLog::where('action', 'settings.updated')->latest('id')->firstOrFail();
        $this->assertStringContainsString('payment settings', $log->description);
        $this->assertStringNotContainsString('top-secret-value', json_encode($log->toArray()));

        // User created
        $this->actingAs($this->admin)->post(route('admin.users.store'), ['name' => 'New Person', 'email' => 'new@example.com', 'password' => 'Secret123!', 'password_confirmation' => 'Secret123!', 'role' => 'student', 'is_active' => 1]);
        $this->assertSame('Created student New Person (new@example.com)', ActivityLog::where('action', 'user.created')->value('description'));

        // Viewer: own organization only, filters, CSV.
        $otherOrg = \App\Models\Organization::create(['name' => 'Other', 'status' => 'active']);
        \App\Support\ActivityLog::record('settings.updated', null, 'Other org secret change', organizationId: $otherOrg->id, user: $this->makeUser('org_admin', $otherOrg));

        $page = $this->actingAs($this->admin)->get(route('admin.activity.index'))->assertOk()->assertSee('Failed sign-in')->assertSee('Created student New Person')->assertDontSee('Other org secret change');
        $this->actingAs($this->admin)->get(route('admin.activity.index', ['group' => 'auth']))->assertOk()->assertDontSee('Created student New Person')->assertSee('Signed in');
        $this->actingAs($this->admin)->get(route('admin.activity.index', ['q' => 'new@example']))->assertOk()->assertSee('Created student New Person')->assertDontSee('Failed sign-in as');
        $csv = $this->actingAs($this->admin)->get(route('admin.activity.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Created student New Person', $csv);
        $this->assertStringNotContainsString('Other org secret change', $csv);
        $this->actingAs($this->teacher)->get(route('admin.activity.index'))->assertRedirect();

        $super = $this->makeUser('super_admin');
        $this->actingAs($super)->get(route('superadmin.activity.index'))->assertOk()->assertSee('Other org secret change')->assertSee('Failed sign-in as nobody@example.com');
        $this->actingAs($super)->get(route('superadmin.activity.index', ['organization' => $otherOrg->id]))->assertOk()->assertDontSee('Created student New Person');
    }

    public function test_grading_is_logged_with_the_marks(): void
    {
        $course = $this->makeCourse();
        $lesson = $this->makeLesson($course, ['content_type' => 'assignment', 'is_published' => true]);
        $assignment = \App\Models\Assignment::create(['course_id' => $course->id, 'lesson_id' => $lesson->id, 'title' => 'Essay', 'submission_type' => 'text', 'max_marks' => 10, 'is_published' => true]);
        $submission = \App\Models\AssignmentSubmission::create(['assignment_id' => $assignment->id, 'user_id' => $this->student->id, 'status' => 'submitted', 'submitted_at' => now(), 'text_answer' => 'My essay']);

        $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $submission), ['action' => 'grade', 'marks' => 7.5, 'feedback' => 'Good'])->assertSessionHasNoErrors();
        $this->assertStringEndsWith('"Essay": 7.5 / 10', ActivityLog::where('action', 'grading.assignment')->value('description'));
    }

    public function test_old_entries_are_pruned(): void
    {
        \App\Support\ActivityLog::record('auth.login', $this->teacher, 'old', user: $this->teacher);
        ActivityLog::query()->update(['created_at' => now()->subDays(400)]);
        \App\Support\ActivityLog::record('auth.login', $this->teacher, 'new', user: $this->teacher);

        $this->artisan('lms:prune-activity')->expectsOutputToContain('Deleted 1 activity log entry older than 365 days.')->assertSuccessful();
        $this->assertSame(['new'], ActivityLog::pluck('description')->all());
        $this->artisan('lms:prune-activity --days=5')->expectsOutputToContain('older than 30 days')->assertSuccessful(); // minimum 30

        // Retention is set in System Settings → Security & privacy.
        $super = $this->makeUser('super_admin');
        $this->actingAs($super)->put(route('superadmin.settings.update', 'security'), ['activity_log_days' => 10])->assertSessionHasErrors('activity_log_days');
        $this->actingAs($super)->put(route('superadmin.settings.update', 'security'), ['activity_log_days' => 90])->assertSessionHasNoErrors();
        $this->artisan('lms:prune-activity')->expectsOutputToContain('older than 90 days')->assertSuccessful();
        $this->actingAs($this->admin)->get(route('admin.activity.index'))->assertSee('Kept for 90 days');
    }
}
