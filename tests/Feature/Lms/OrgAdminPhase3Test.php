<?php

namespace Tests\Feature\Lms;

use App\Models\Enrollment;
use App\Models\QuizAttempt;
use App\Services\OrganizationMailer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrgAdminPhase3Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
    }

    public function test_dashboard_shows_course_enrollment_and_performance_stats(): void
    {
        $course = $this->makeCourse(['title' => 'Algebra Basics']);
        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $course->id]);
        $quiz = $this->makeQuiz($course);
        QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'started_at' => now(), 'completed_at' => now(), 'status' => 'graded', 'percentage' => 80, 'passed' => true, 'score' => 8, 'max_score' => 10]);
        QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'started_at' => now(), 'completed_at' => now(), 'status' => 'completed', 'percentage' => 40, 'score' => 4, 'max_score' => 10, 'attempt_number' => 2]);

        $response = $this->actingAs($this->admin)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('Recent Courses')
            ->assertSee('Algebra Basics')
            ->assertSee('Recent Enrollments')
            ->assertSee($this->student->name)
            ->assertSee('Student Performance')
            ->assertSee('80%')
            ->assertSee('waiting for manual grading');

        $stats = $response->viewData('stats');
        $this->assertSame(1, $stats['total_courses']);
        $this->assertSame(1, $stats['total_enrollments']);
        $this->assertSame(1, $stats['pending_grading']);
        $this->assertEquals(100.0, $stats['pass_rate']);
    }

    public function test_dashboard_does_not_leak_other_organizations_data(): void
    {
        $other = \App\Models\Organization::create(['name' => 'Other Org']);
        $otherTeacher = $this->makeUser('teacher', $other);
        $this->makeCourse(['title' => 'Secret Other Course'], $other, $otherTeacher);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Secret Other Course');
    }

    public function test_test_email_uses_default_mailer_when_no_smtp_set(): void
    {
        Mail::fake();

        $this->actingAs($this->admin)
            ->post(route('admin.settings.test-email'), ['test_email' => 'check@example.com'])
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHas('success');
    }

    public function test_test_email_requires_valid_address(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.test-email'), ['test_email' => 'nope'])
            ->assertSessionHasErrors('test_email');
    }

    public function test_organization_smtp_config_is_built_from_settings(): void
    {
        $this->org->update([
            'mail_host' => 'smtp.example.com',
            'mail_port' => 465,
            'mail_username' => 'user',
            'mail_password' => 'secret',
            'mail_encryption' => 'ssl',
            'mail_from_address' => 'noreply@example.com',
        ]);

        $mailer = app(OrganizationMailer::class);
        $config = $mailer->smtpConfig($this->org->fresh());

        $this->assertSame('smtps', $config['scheme']);
        $this->assertSame('smtp.example.com', $config['host']);
        $this->assertSame(465, $config['port']);
        $this->assertSame('secret', $config['password']);
        $this->assertSame('noreply@example.com', $mailer->from($this->org->fresh())['address']);
    }

    public function test_brand_colors_are_applied_to_admin_layout(): void
    {
        $this->org->update(['primary_color' => '#123456']);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('--brand-primary: #123456', false);
    }

    public function test_deleting_a_teacher_reassigns_their_courses_instead_of_deleting_them(): void
    {
        $course = $this->makeCourse();

        $this->actingAs($this->admin)
            ->delete(route('admin.users.destroy', $this->teacher))
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseHas('courses', ['id' => $course->id, 'teacher_id' => $this->admin->id]);
    }
}
