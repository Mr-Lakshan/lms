<?php

namespace Tests\Feature\Lms;

use App\Models\Enrollment;
use App\Services\PlatformSettings;
use App\Support\OrgCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PerformancePhase14Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
    }

    private function addData(int $students, int $courses): void
    {
        $people = collect(range(1, $students))->map(fn () => $this->makeUser('student', $this->org));
        foreach (range(1, $courses) as $i) {
            $course = $this->makeCourse(['title' => 'Course ' . uniqid()]);
            foreach (range(1, 3) as $l) {
                $this->makeLesson($course, ['is_published' => true]);
            }
            $this->makeQuiz($course);
            foreach ($people->random(min(5, $students)) as $s) {
                Enrollment::firstOrCreate(['user_id' => $s->id, 'course_id' => $course->id]);
            }
            Enrollment::firstOrCreate(['user_id' => $this->student->id, 'course_id' => $course->id]);
        }
    }

    private function queries(\App\Models\User $user, string $url): int
    {
        Cache::flush();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get($url)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    /** No "N+1": the number of queries doesn't grow with the amount of data. */
    public function test_query_counts_do_not_grow_with_data(): void
    {
        $pages = fn () => [
            'admin dashboard' => [$this->admin, route('admin.dashboard')],
            'analytics' => [$this->admin, route('admin.analytics')],
            'courses' => [$this->admin, route('admin.courses.index')],
            'grading' => [$this->admin, route('admin.grading.index')],
            'teacher dashboard' => [$this->teacher, route('teacher.dashboard')],
            'student dashboard' => [$this->student, route('student.dashboard')],
            'catalog' => [$this->student, route('student.courses.index')],
            'my learning' => [$this->student, route('student.courses.mine')],
        ];

        $this->addData(8, 3);
        $small = collect($pages())->map(fn ($p) => $this->queries(...$p));
        $this->addData(16, 6);
        $large = collect($pages())->map(fn ($p) => $this->queries(...$p));

        foreach ($large as $page => $count) {
            // (A query or two can disappear on later visits, e.g. the built-in Teacher role is created once.)
            $this->assertLessThanOrEqual($small[$page], $count, "Query count grew with data on {$page}: " . json_encode(['small' => $small, 'large' => $large]));
        }
        $this->assertLessThan(45, $large->max());
    }

    /** Cached numbers work with a real (serializing) cache store and refresh when data changes. */
    public function test_dashboard_and_analytics_are_cached_and_refreshed(): void
    {
        config(['cache.default' => 'file']);
        Cache::flush();
        $this->addData(4, 2);

        DB::enableQueryLog();
        $first = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
        $firstCount = count(DB::getQueryLog());
        DB::flushQueryLog();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
        $secondCount = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThan($firstCount - 10, $secondCount, "cache didn't save queries ($firstCount → $secondCount)");
        $students = $first->viewData('stats')['total_students'];

        // A new student: the next page view shows it at once.
        $version = OrgCache::version($this->org->id);
        $this->makeUser('student', $this->org);
        $this->assertGreaterThan($version, OrgCache::version($this->org->id));
        $this->assertSame($students + 1, $this->actingAs($this->admin)->get(route('admin.dashboard'))->viewData('stats')['total_students']);

        // Analytics (every tab) through the file store.
        foreach (['overview', 'users', 'courses', 'enrollments', 'revenue'] as $tab) {
            $this->actingAs($this->admin)->get(route('admin.analytics', $tab === 'overview' ? [] : ['tab' => $tab]))->assertOk();
            $this->actingAs($this->admin)->get(route('admin.analytics', $tab === 'overview' ? [] : ['tab' => $tab]))->assertOk();
        }
        // Enrolling changes the organization's version too (found through the course).
        $version = OrgCache::version($this->org->id);
        Enrollment::create(['user_id' => $this->makeUser('student', $this->org)->id, 'course_id' => $this->makeCourse()->id]);
        $this->assertGreaterThan($version, OrgCache::version($this->org->id));

        // Organizations don't share cached numbers.
        $other = \App\Models\Organization::create(['name' => 'Other', 'status' => 'active']);
        $this->assertSame(0, $this->actingAs($this->makeUser('org_admin', $other))->get(route('admin.dashboard'))->viewData('stats')['total_students']);
        Cache::flush();
    }

    public function test_cdn_serves_media_and_assets(): void
    {
        $super = $this->makeUser('super_admin');
        $this->actingAs($super)->put(route('superadmin.settings.update', 'performance'), ['cdn_url' => 'http://cdn.test'])->assertSessionHasErrors('cdn_url');
        $this->actingAs($super)->put(route('superadmin.settings.update', 'performance'), ['cdn_url' => 'https://cdn.test/'])->assertSessionHasNoErrors();
        app(PlatformSettings::class)->apply();

        $this->assertSame('https://cdn.test/storage/courses/a.jpg', Storage::disk('public')->url('courses/a.jpg'));
        $this->assertSame('https://cdn.test/favicon.ico', asset('favicon.ico'));
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertSee('https://cdn.test/build/assets/', false);
        // Private files still go through the app (permission checks).
        $this->assertStringNotContainsString('cdn.test', route('student.invoices.download', 1));

        // Off again
        $this->actingAs($super)->put(route('superadmin.settings.update', 'performance'), ['cdn_url' => '']);
        app(PlatformSettings::class)->apply();
        $this->assertStringNotContainsString('cdn.test', Storage::disk('public')->url('courses/a.jpg'));
    }

    public function test_performance_settings_page_and_clear_cache(): void
    {
        $super = $this->makeUser('super_admin');
        $page = $this->actingAs($super)->get(route('superadmin.settings.index'))->assertOk()
            ->assertSee('Performance')->assertSee('Cache store')->assertSee('OPcache')->assertSee('Redis')->assertSee('CDN address');

        Cache::put('something', 'x', 60);
        $this->actingAs($super)->post(route('superadmin.settings.clear-cache'))->assertSessionHas('success');
        $this->assertNull(Cache::get('something'));
        $this->assertSame(1, \App\Models\ActivityLog::where('description', 'Cleared the application cache')->count());
        $this->actingAs($this->admin)->post(route('superadmin.settings.clear-cache'))->assertRedirect();
    }

    public function test_images_load_lazily(): void
    {
        $course = $this->makeCourse(['thumbnail' => 'courses/a.jpg']);
        $html = $this->actingAs($this->student)->get(route('student.courses.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<img loading="lazy" decoding="async"[^>]+courses\/a\.jpg/', $html);
    }
}
