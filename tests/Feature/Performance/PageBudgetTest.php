<?php

namespace Tests\Feature\Performance;

use App\Models;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Lms\CreatesLmsData;
use Tests\Feature\Security\WalksRoutes;
use Tests\TestCase;

/**
 * Phase 15 performance tests: every page, for every role, with a busy school
 * (120 students, 6 courses, quiz attempts, submissions) must stay inside a budget of
 * database queries and time. A page that suddenly needs many more queries usually
 * means a loop is loading data one row at a time (N+1).
 */
class PageBudgetTest extends TestCase
{
    use RefreshDatabase, CreatesLmsData, WalksRoutes;

    /** Most queries any single page may run. */
    private const MAX_QUERIES = 60;

    /** Slowest any page may be here (in-memory test database, so real servers have more room). */
    private const MAX_MS = 1500;

    public function test_every_page_stays_inside_its_budget(): void
    {
        [$params, $users] = $this->seedSchool('Busy School');
        $this->addCrowd($params);

        $over = [];
        $report = [];
        foreach ($this->routes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! ($roles = $this->roles($route)) || ! $url = $this->url($route, $params)) {
                continue;
            }
            foreach ($roles as $role) {
                $this->actingAs($users[$role]);
                $this->get($url); // warm up caches and compiled views

                DB::flushQueryLog();
                DB::enableQueryLog();
                $start = hrtime(true);
                $res = $this->get($url);
                $ms = (hrtime(true) - $start) / 1e6;
                $queries = count(DB::getQueryLog());
                DB::disableQueryLog();

                if ($res->getStatusCode() >= 400) {
                    continue;
                }
                $report[] = [$queries, round($ms), "{$route->getName()} ({$role})"];
                if ($queries > self::MAX_QUERIES || $ms > self::MAX_MS) {
                    $over[] = sprintf('%s (%s): %d queries, %d ms', $route->getName(), $role, $queries, $ms);
                }
            }
        }

        if (getenv('LMS_PERF_REPORT')) {
            rsort($report);
            fwrite(STDERR, "\nBusiest pages (queries, ms, page):\n" . implode("\n", array_map(fn ($r) => sprintf('%4d %6d  %s', ...$r), array_slice($report, 0, 15))) . "\n");
        }

        $this->assertGreaterThan(100, count($report));
        $this->assertSame([], $over);
    }

    /** Lots of students and activity in the seeded school. */
    private function addCrowd(array $params): void
    {
        $org = $params['models'][Models\Organization::class];
        $quiz = $params['models'][Models\Quiz::class];
        $assignment = $params['models'][Models\Assignment::class];
        $teacher = Models\User::where('organization_id', $org->id)->where('role', 'teacher')->first();
        $this->org = $org;
        $this->teacher = $teacher;

        $courses = collect([$params['models'][Models\Course::class]]);
        for ($i = 2; $i <= 6; $i++) {
            $course = $this->makeCourse(['title' => "Course {$i}"]);
            $this->makeLesson($course);
            $courses->push($course);
        }

        for ($i = 0; $i < 120; $i++) {
            $student = $this->makeUser('student', $org);
            foreach ($courses->random(3) as $course) {
                Models\Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id, 'progress' => rand(0, 100)]);
            }
            if ($i % 2 === 0) {
                Models\QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $student->id, 'started_at' => now()->subHour(), 'completed_at' => now(),
                    'status' => $i % 4 ? 'graded' : 'completed', 'score' => 4, 'max_score' => 10, 'percentage' => 40 + $i % 60, 'passed' => $i % 3 > 0]);
            }
            if ($i % 3 === 0) {
                Models\AssignmentSubmission::create(['assignment_id' => $assignment->id, 'user_id' => $student->id, 'status' => 'submitted', 'submitted_at' => now(), 'text_answer' => 'Answer ' . $i]);
            }
        }
    }
}
