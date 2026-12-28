<?php

namespace Tests\Feature\Lms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\Organization;
use App\Models\User;
use App\Services\ProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AnalyticsPhase10Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $paid;
    protected Course $free;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-01 12:00:00'));
        $this->setUpOrganization();
        $this->paid = $this->makeCourse(['title' => 'Paid Python', 'price' => 1000]);
        $this->free = $this->makeCourse(['title' => 'Free English', 'price' => 0]);
    }

    private function enrollAt(User $student, Course $course, string $date, array $attrs = []): Enrollment
    {
        return Enrollment::create(array_merge([
            'user_id' => $student->id, 'course_id' => $course->id, 'status' => 'active',
            'enrolled_at' => Carbon::parse($date), 'amount_paid' => $course->price,
        ], $attrs));
    }

    public function test_all_tabs_render_for_admin_with_every_range(): void
    {
        $this->enrollAt($this->student, $this->paid, '2026-11-20');
        $this->actingAs($this->admin);

        foreach (['overview', 'users', 'courses', 'enrollments', 'revenue'] as $tab) {
            foreach (['7d', '30d', '90d', '12m', 'ytd'] as $range) {
                $this->get(route('admin.analytics', ['tab' => $tab, 'range' => $range]))->assertOk()->assertSee('Analytics');
            }
        }

        $this->get(route('admin.analytics', ['tab' => 'courses', 'sort' => 'revenue']))->assertOk()->assertSeeInOrder(['Paid Python', 'Free English']);
        $this->get(route('admin.analytics', ['tab' => 'courses', 'sort' => 'title']))->assertOk()->assertSeeInOrder(['Free English', 'Paid Python']);
        $this->get('/admin/analytics/unknown')->assertNotFound();
        $this->get(route('admin.dashboard'))->assertSee('View analytics');
    }

    public function test_only_org_admins_can_open_analytics(): void
    {
        $this->actingAs($this->teacher)->get(route('admin.analytics'))->assertRedirect();
        $this->actingAs($this->student)->get(route('admin.analytics'))->assertRedirect();
        $this->actingAs($this->teacher)->get(route('admin.analytics.export', 'overview'))->assertRedirect();
    }

    public function test_overview_kpis_trend_and_previous_period(): void
    {
        // Selected: last 30 days = Nov 2 – Dec 1. Previous: Oct 3 – Nov 1.
        $s2 = $this->makeUser('student', $this->org);
        $s3 = $this->makeUser('student', $this->org);
        $this->enrollAt($this->student, $this->paid, '2026-11-10', ['status' => 'completed', 'completed_at' => '2026-11-25']);
        $this->enrollAt($s2, $this->free, '2026-11-28');
        $this->enrollAt($s3, $this->paid, '2026-10-15'); // previous period

        $response = $this->actingAs($this->admin)->get(route('admin.analytics', ['range' => '30d']))->assertOk();
        $data = $response->viewData('data');

        $this->assertEquals(2, $data['kpis']['enrollments']['value']);
        $this->assertEquals(1, $data['kpis']['enrollments']['previous']);
        $this->assertEquals(100.0, $data['kpis']['enrollments']['delta']);
        $this->assertEquals(1, $data['kpis']['completions']['value']);
        $this->assertNull($data['kpis']['completions']['delta']); // new: none before
        $this->assertEquals(1000, $data['kpis']['revenue']['value']);
        $this->assertTrue($data['kpis']['avg_score']['empty']);

        // Daily buckets: 30 labels, the enrollments land on the right days.
        $trend = $data['trend'];
        $this->assertCount(30, $trend['labels']);
        $this->assertSame(2, array_sum($trend['series'][0]['data']));
        $this->assertSame(1, $trend['series'][0]['data'][array_search('Nov 10', $trend['labels'])]);
        $this->assertSame(1, $trend['series'][1]['data'][array_search('Nov 25', $trend['labels'])]);
        $this->assertSame(3, $data['totals']['enrollments']);
    }

    public function test_granularity_switches_with_range(): void
    {
        $this->actingAs($this->admin);
        $this->assertSame('day', $this->get(route('admin.analytics', ['range' => '30d']))->viewData('range')['granularity']);
        $this->assertSame('week', $this->get(route('admin.analytics', ['range' => '90d']))->viewData('range')['granularity']);
        $this->assertSame('month', $this->get(route('admin.analytics', ['range' => '12m']))->viewData('range')['granularity']);
        $this->assertCount(12, $this->get(route('admin.analytics', ['range' => '12m']))->viewData('data')['trend']['labels']);

        // Custom range with from/to swapped is corrected.
        $range = $this->get(route('admin.analytics', ['range' => 'custom', 'from' => '2026-08-31', 'to' => '2026-06-01']))->viewData('range');
        $this->assertSame('2026-06-01', $range['from']->format('Y-m-d'));
        $this->assertSame('2026-08-31', $range['to']->format('Y-m-d'));

        // Garbage input falls back to the default.
        $this->get(route('admin.analytics', ['range' => 'custom', 'from' => 'not-a-date']))->assertOk();
    }

    public function test_other_organizations_are_never_counted(): void
    {
        $other = Organization::create(['name' => 'Other School', 'status' => 'active']);
        $otherTeacher = $this->makeUser('teacher', $other);
        $otherCourse = $this->makeCourse(['title' => 'Other Course', 'price' => 5000], $other, $otherTeacher);
        $this->enrollAt($this->makeUser('student', $other), $otherCourse, '2026-11-20');
        $this->enrollAt($this->student, $this->paid, '2026-11-20');

        $this->actingAs($this->admin);
        $overview = $this->get(route('admin.analytics'))->viewData('data');
        $this->assertEquals(1, $overview['kpis']['enrollments']['value']);
        $this->assertEquals(1000, $overview['totals']['revenue']);

        $this->get(route('admin.analytics', ['tab' => 'courses']))->assertDontSee('Other Course');
        $this->get(route('admin.analytics', ['tab' => 'revenue']))->assertDontSee('Other Course');
    }

    public function test_enrollment_records_price_once(): void
    {
        $progress = app(ProgressService::class);
        $enrollment = $progress->enroll($this->student, $this->paid, $this->admin);
        $this->assertEquals(1000, (float) $enrollment->amount_paid);

        // Price change later doesn't rewrite history; drop + re-enroll doesn't charge twice.
        $this->paid->update(['price' => 1500]);
        $progress->unenroll($enrollment);
        $again = $progress->enroll($this->student, $this->paid, $this->admin);
        $this->assertEquals(1000, (float) $again->amount_paid);

        $this->assertEquals(0, (float) $progress->enroll($this->makeUser('student', $this->org), $this->free)->amount_paid);
    }

    public function test_admin_can_adjust_amount_paid_but_teacher_cannot(): void
    {
        $enrollment = $this->enrollAt($this->student, $this->paid, '2026-11-20');

        $this->actingAs($this->admin)->get(route('admin.courses.students', $this->paid))->assertSee('Paid')->assertSee('1000.00');
        $this->actingAs($this->admin)->get(route('admin.courses.students', $this->free))->assertDontSee('amount_paid');

        $this->actingAs($this->admin)->patch(route('admin.courses.enrollments.update', [$this->paid, $enrollment]), ['amount_paid' => 250])
            ->assertSessionHas('success', 'Amount updated.');
        $this->assertEquals(250, (float) $enrollment->fresh()->amount_paid);
        $this->assertSame('active', $enrollment->fresh()->status);

        $this->actingAs($this->admin)->patch(route('admin.courses.enrollments.update', [$this->paid, $enrollment]), ['amount_paid' => -5])
            ->assertSessionHasErrors('amount_paid');

        // Status change still works on its own.
        $this->actingAs($this->admin)->patch(route('admin.courses.enrollments.update', [$this->paid, $enrollment]), ['status' => 'dropped']);
        $this->assertSame('dropped', $enrollment->fresh()->status);
        $this->assertEquals(250, (float) $enrollment->fresh()->amount_paid);

        $this->actingAs($this->teacher)->patch(route('admin.courses.enrollments.update', [$this->paid, $enrollment]), ['amount_paid' => 0])->assertForbidden(); // Phase 14.1: 403 instead of a redirect
        $this->assertEquals(250, (float) $enrollment->fresh()->amount_paid);
    }

    public function test_revenue_report(): void
    {
        $this->actingAs($this->admin)->get(route('admin.analytics', ['tab' => 'revenue']))->assertSee('Paid Python');

        $this->paid->update(['price' => 0]);
        $this->actingAs($this->admin)->get(route('admin.analytics', ['tab' => 'revenue']))->assertSee('No paid courses yet');

        $this->paid->update(['price' => 1000]);
        $this->enrollAt($this->student, $this->paid, '2026-11-05');
        $this->enrollAt($this->makeUser('student', $this->org), $this->paid, '2026-11-20', ['amount_paid' => 500]); // discount
        $this->enrollAt($this->makeUser('student', $this->org), $this->paid, '2026-11-21', ['amount_paid' => 0]);   // scholarship
        $this->enrollAt($this->makeUser('student', $this->org), $this->paid, '2025-06-01');                         // long ago

        $data = $this->actingAs($this->admin)->get(route('admin.analytics', ['tab' => 'revenue', 'range' => '30d']))->viewData('data');
        $this->assertEquals(1500, $data['total']);
        $this->assertSame(2, $data['paid_enrollments']);
        $this->assertEquals(750, $data['average']);
        $this->assertEquals(2500, $data['all_time']);
        $this->assertEquals(1500, array_sum($data['trend']['series'][0]['data']));
        $this->assertEquals(1500, (float) $data['by_course']->firstWhere('id', $this->paid->id)->period_revenue);
    }

    public function test_users_courses_and_enrollments_reports(): void
    {
        $lesson = $this->makeLesson($this->paid);
        $enrollment = $this->enrollAt($this->student, $this->paid, '2026-11-20', ['last_accessed_at' => now()->subDays(2), 'progress_percentage' => 50]);
        LessonProgress::create(['user_id' => $this->student->id, 'lesson_id' => $lesson->id, 'enrollment_id' => $enrollment->id,
            'started_at' => now()->subDays(2), 'last_viewed_at' => now()->subDays(2), 'completed_at' => now()->subDays(2), 'time_spent_seconds' => 1800]);
        $this->makeUser('student', $this->org); // never enrolled
        $this->enrollAt($this->makeUser('student', $this->org), $this->free, '2026-11-25', ['status' => 'dropped']);

        $this->actingAs($this->admin);

        $users = $this->get(route('admin.analytics', ['tab' => 'users']))->assertOk()->assertSee($this->student->name)->viewData('data');
        $this->assertSame(1, $users['engagement']['active_30d']);
        $this->assertSame(1, $users['engagement']['never_enrolled']);
        $this->assertSame(1, array_sum($users['active']['series'][0]['data']));
        $this->assertSame(1800, (int) $users['top_learners']->first()->seconds);

        $courses = $this->get(route('admin.analytics', ['tab' => 'courses']))->viewData('data');
        $row = $courses['rows']->firstWhere('id', $this->paid->id);
        $this->assertSame(1, $row['students']);
        $this->assertEquals(50, $row['avg_progress']);
        $this->assertSame(1, $courses['rows']->firstWhere('id', $this->free->id)['dropped']);

        $enroll = $this->get(route('admin.analytics', ['tab' => 'enrollments']))->assertSee('Latest enrollments')->viewData('data');
        $this->assertSame(2, $enroll['period']['enrollments']);
        $this->assertSame(1, $enroll['status']['dropped']);
    }

    public function test_csv_export(): void
    {
        $this->makeCourse(['title' => '=HYPERLINK("http://evil")']);
        $this->enrollAt($this->student, $this->paid, '2026-11-20');
        $this->actingAs($this->admin);

        $response = $this->get(route('admin.analytics.export', ['tab' => 'courses', 'range' => '30d']))->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('Course,Status,Teacher', $csv);
        $this->assertStringContainsString('Paid Python', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);

        foreach (['overview', 'users', 'enrollments', 'revenue'] as $tab) {
            $csv = $this->get(route('admin.analytics.export', ['tab' => $tab]))->assertOk()->streamedContent();
            $this->assertStringContainsString('Period,', $csv);
        }
    }

    public function test_currency_symbol_is_configurable(): void
    {
        config(['lms.currency_symbol' => '₹']);
        $this->enrollAt($this->student, $this->paid, '2026-11-20');

        $this->actingAs($this->admin)->get(route('admin.analytics', ['tab' => 'revenue']))->assertSee('₹1,000.00');
        $this->actingAs($this->student)->get(route('student.courses.index'))->assertSee('₹1,000.00');
    }
}
