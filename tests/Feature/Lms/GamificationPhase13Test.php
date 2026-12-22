<?php

namespace Tests\Feature\Lms;

use App\Livewire\TakeQuiz;
use App\Models\Assignment;
use App\Models\Badge;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Organization;
use App\Models\PointTransaction;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\GamificationService;
use App\Services\ProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class GamificationPhase13Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->setUpOrganization();
        $this->course = $this->makeCourse(['title' => 'Physics']);
        $this->enroll($this->student, $this->course);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function enroll(User $user, Course $course): Enrollment
    {
        return Enrollment::create(['user_id' => $user->id, 'course_id' => $course->id, 'status' => 'active', 'enrolled_at' => now()]);
    }

    private function game(): GamificationService
    {
        return app(GamificationService::class);
    }

    private function points(User $user): int
    {
        return (int) $user->fresh()->points;
    }

    private function types(User $user): array
    {
        return $user->fresh()->notifications()->get()->pluck('data.type')->sort()->values()->all();
    }

    private function settings(array $changes): void
    {
        $this->org->forceFill(['gamification' => array_merge($this->org->fresh()->gamification ?? [], $changes)])->save();
        $this->student->unsetRelation('organization');
    }

    private function completeLessons(int $count, ?User $user = null): void
    {
        $user ??= $this->student;
        for ($i = 0; $i < $count; $i++) {
            app(ProgressService::class)->markComplete($user, $this->makeLesson($this->course, ['title' => "Extra {$i}", 'is_published' => true]));
        }
    }

    /* ---------- Points, streaks, levels ---------- */

    public function test_lessons_earn_points_once_and_first_badge(): void
    {
        $this->makeLesson($this->course, ['title' => 'Keep the course open', 'is_published' => true]);
        $lesson = $this->makeLesson($this->course, ['title' => 'Motion', 'is_published' => true]);
        $progress = app(ProgressService::class);

        $progress->markComplete($this->student, $lesson);
        $progress->markIncomplete($this->student, $lesson);
        $progress->markComplete($this->student, $lesson);

        $this->assertSame(10, $this->points($this->student));
        $this->assertSame(1, PointTransaction::where('action', 'lesson_completed')->count());
        $this->assertTrue($this->student->fresh()->badges()->where('key', 'first_lesson')->exists());
        $this->assertSame(['badge_earned'], $this->types($this->student));
        $this->assertSame(1, $this->student->fresh()->streak_days);

        // Staff never earn points.
        $this->enroll($this->teacher, $this->course);
        $this->assertNull($this->game()->award($this->teacher, 'lesson_completed', $lesson, $this->course->id));
    }

    public function test_streak_counts_days_in_a_row(): void
    {
        $lessons = collect(range(1, 4))->map(fn ($i) => $this->makeLesson($this->course, ['title' => "L{$i}", 'is_published' => true]));
        $progress = app(ProgressService::class);

        foreach (['2026-12-10 09:00', '2026-12-11 20:00', '2026-12-12 07:00'] as $i => $day) {
            Carbon::setTestNow(Carbon::parse($day));
            $progress->markComplete($this->student->fresh(), $lessons[$i]);
        }
        $this->assertSame(3, $this->student->fresh()->streak_days);
        $this->assertSame(3, $this->game()->currentStreak($this->student->fresh()));

        // A missed day resets it; the best streak is kept.
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00'));
        $this->assertSame(0, $this->game()->currentStreak($this->student->fresh()));
        $progress->markComplete($this->student->fresh(), $lessons[3]);
        $this->assertSame(1, $this->student->fresh()->streak_days);
        $this->assertSame(3, $this->student->fresh()->best_streak);
    }

    public function test_levels_and_level_up_notification(): void
    {
        $settings = $this->org->gamificationSettings();
        $this->assertSame(['number' => 1, 'name' => 'Beginner'], array_intersect_key($this->game()->level(0, $settings), ['number' => 1, 'name' => 1]));
        $this->assertSame('Learner', $this->game()->level(100, $settings)['name']);
        $this->assertSame(40, $this->game()->level(160, $settings)['progress']);
        $this->assertSame('Legend', $this->game()->level(99999, $settings)['name']);

        $this->game()->adjust($this->student, 120, 'Great project', $this->admin);
        $this->assertContains('level_up', $this->types($this->student));
        $this->assertStringContainsString('Level 2: Learner', $this->student->fresh()->notifications()->where('data->type', 'level_up')->first()->data['title']);
    }

    public function test_quiz_points_and_perfect_bonus(): void
    {
        $quiz = $this->makeQuiz($this->course, [], false);
        [$single, $multi, $tf] = $quiz->questions->all();

        $this->actingAs($this->student);
        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])
            ->set("answers.{$single->id}", '1')->set("answers.{$multi->id}", ['0', '2'])->set("answers.{$tf->id}", 'true')
            ->call('submitQuiz');

        $actions = PointTransaction::where('user_id', $this->student->id)->pluck('points', 'action')->all();
        $this->assertSame(20, $actions['quiz_passed']);
        $this->assertSame(10, $actions['quiz_perfect']);
        $this->assertSame(10, $actions['lesson_completed']); // the quiz lesson
        $this->assertTrue($this->student->fresh()->badges()->where('key', 'perfectionist')->exists());

        // Passing again gives nothing new.
        $before = $this->points($this->student);
        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])
            ->set("answers.{$single->id}", '1')->set("answers.{$multi->id}", ['0', '2'])->set("answers.{$tf->id}", 'true')
            ->call('submitQuiz');
        $this->assertSame($before, $this->points($this->student));
    }

    public function test_assignments_on_time_only_and_course_completion(): void
    {
        $make = function (string $title, $due) {
            $lesson = $this->makeLesson($this->course, ['title' => $title, 'content_type' => 'assignment', 'is_published' => true]);
            return Assignment::create([
                'course_id' => $this->course->id, 'lesson_id' => $lesson->id, 'title' => $title, 'instructions' => 'Write',
                'submission_type' => 'text', 'max_marks' => 10, 'pass_marks' => 5, 'due_at' => $due,
                'allow_late' => true, 'allow_resubmission' => true, 'is_published' => true,
            ]);
        };
        $onTime = $make('On time', now()->addDay());
        $late = $make('Late', now()->subDay());

        $this->actingAs($this->student)->post(route('student.assignments.submit', [$this->course, $onTime->lesson]), ['text_answer' => 'Done']);
        $this->actingAs($this->student)->post(route('student.assignments.submit', [$this->course, $onTime->lesson]), ['text_answer' => 'Again']);
        $this->actingAs($this->student)->post(route('student.assignments.submit', [$this->course, $late->lesson]), ['text_answer' => 'Sorry']);

        $this->assertSame(1, PointTransaction::where('action', 'assignment_on_time')->count());
        $this->assertSame(15, $this->points($this->student));

        // Finishing every lesson of the course: +100 and the badge.
        foreach ([$onTime, $late] as $a) {
            $sub = $a->submissions()->where('user_id', $this->student->id)->first();
            $this->actingAs($this->teacher)->put(route('admin.assignments.submissions.grade', $sub), ['action' => 'grade', 'marks' => 8, 'feedback' => 'Good']);
        }
        $this->assertSame('completed', Enrollment::where('user_id', $this->student->id)->first()->status);
        $this->assertSame(100, (int) PointTransaction::where('action', 'course_completed')->value('points'));
        $this->assertTrue($this->student->fresh()->badges()->where('key', 'course_finisher')->exists());
    }

    public function test_forum_points_daily_cap_and_answers(): void
    {
        $classmate = $this->makeUser('student', $this->org);
        $this->enroll($classmate, $this->course);

        $this->actingAs($this->student)->post(route('forum.store', $this->course), ['title' => 'Question about gravity', 'body' => 'Why do things fall?']);
        $topic = \App\Models\ForumTopic::firstOrFail();
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($this->student)->post(route('forum.reply', $topic), ['body' => "Thought {$i}"]);
        }
        $this->assertSame(10, $this->points($this->student)); // capped at 10 a day

        $this->actingAs($classmate)->post(route('forum.reply', $topic), ['body' => 'Mass attracts mass.']);
        $answer = \App\Models\ForumPost::where('user_id', $classmate->id)->first();
        $this->actingAs($this->student)->post(route('forum.answer', $topic), ['post_id' => $answer->id]);
        $this->actingAs($this->student)->post(route('forum.answer', $topic), ['post_id' => $answer->id]); // unmark
        $this->actingAs($this->student)->post(route('forum.answer', $topic), ['post_id' => $answer->id]); // mark again

        $this->assertSame(2 + 15, $this->points($classmate)); // reply + answer, once
    }

    public function test_switched_off_means_no_points_and_no_pages(): void
    {
        $this->settings(['enabled' => false]);
        $this->completeLessons(1);
        $this->assertSame(0, $this->points($this->student));

        $this->actingAs($this->student)->get(route('student.achievements'))->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->student)->get(route('student.rewards'))->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->student)->get(route('leaderboard'))->assertRedirect();
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertDontSee(route('student.achievements'));
    }

    /* ---------- Leaderboard ---------- */

    public function test_leaderboard_periods_courses_and_visibility(): void
    {
        $ann = $this->makeUser('student', $this->org, ['name' => 'Ann Top']);
        $bob = $this->makeUser('student', $this->org, ['name' => 'Bob Middle']);
        $other = $this->makeUser('student', Organization::create(['name' => 'Other', 'status' => 'active']), ['name' => 'Outsider']);
        $chem = $this->makeCourse(['title' => 'Chemistry']);

        Carbon::setTestNow(Carbon::parse('2026-11-02 10:00'));
        $this->game()->adjust($ann, 500, 'Old work', $this->admin);
        Carbon::setTestNow(Carbon::parse('2026-12-16 10:00'));
        $this->game()->award($bob, 'course_completed', $chem, $chem->id);
        $this->game()->award($this->student, 'course_completed', $this->course, $this->course->id);
        $this->game()->award($this->student, 'lesson_completed', $this->makeLesson($this->course), $this->course->id);
        $this->game()->adjust($other, 9999, 'Elsewhere', $this->admin);

        $names = fn (string $period, ?int $course = null) => $this->game()->leaderboard($this->org, $period, $course)->map(fn ($r) => $r['user']->name)->all();
        $this->assertSame(['Ann Top', $this->student->name, 'Bob Middle'], $names('all'));
        $this->assertSame([$this->student->name, 'Bob Middle'], $names('month'));
        $this->assertSame(['Bob Middle'], $names('all', $chem->id));
        $this->assertSame(['rank' => 2, 'points' => 110, 'of' => 3], $this->game()->rankOf($this->student->fresh(), 'all'));

        // Spending points doesn't move anyone down.
        $reward = Reward::create(['organization_id' => $this->org->id, 'title' => 'Sticker', 'cost' => 100, 'icon' => '🎁', 'is_active' => true]);
        $this->game()->redeem($this->student->fresh(), $reward);
        $this->assertSame(110, $this->game()->rankOf($this->student->fresh(), 'all')['points']);

        $this->actingAs($this->student)->get(route('leaderboard', ['period' => 'all']))->assertOk()
            ->assertSee('Ann Top')->assertSee('#2')->assertDontSee('Outsider');
        $this->actingAs($this->teacher)->get(route('leaderboard'))->assertOk()->assertSee('Bob Middle');

        // Hidden from students, still visible to staff.
        $this->settings(['show_leaderboard' => false]);
        $this->actingAs($this->student->fresh())->get(route('leaderboard'))->assertRedirect(route('student.dashboard'));
        $this->actingAs($this->admin)->get(route('leaderboard'))->assertOk();
    }

    /* ---------- Badges (admin) ---------- */

    public function test_custom_and_manual_badges(): void
    {
        $this->completeLessons(3);
        $this->actingAs($this->admin)->get(route('admin.gamification.badges'))->assertOk()->assertSee('Bookworm');

        // A new automatic badge goes straight to students who already qualify.
        $this->actingAs($this->admin)->post(route('admin.gamification.badges.store'), [
            'name' => 'Hat Trick', 'description' => 'Three lessons', 'icon' => '🎯', 'color' => 'rose',
            'criteria' => 'lessons_completed', 'threshold' => 3, 'points_reward' => 5, 'is_active' => 1,
        ])->assertRedirect(route('admin.gamification.badges'));
        $hat = Badge::where('name', 'Hat Trick')->first();
        $this->assertTrue($this->student->fresh()->badges()->whereKey($hat->id)->exists());
        $this->assertSame(1, PointTransaction::where('action', 'badge')->where('subject_id', $hat->id)->count());

        $this->actingAs($this->admin)->post(route('admin.gamification.badges.store'), ['name' => 'x', 'icon' => '💩', 'color' => 'pink', 'criteria' => 'lessons_completed'])
            ->assertSessionHasErrors(['icon', 'color', 'threshold']);

        // Manual badge: give, refuse duplicate, remove.
        $this->actingAs($this->admin)->post(route('admin.gamification.badges.store'), ['name' => 'Class Helper', 'icon' => '🤝', 'color' => 'sky', 'criteria' => 'manual', 'is_active' => 1]);
        $helper = Badge::where('name', 'Class Helper')->first();
        $this->actingAs($this->admin)->post(route('admin.gamification.badges.award', $helper), ['user_id' => $this->student->id, 'note' => 'Thanks!'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.gamification.badges.award', $helper), ['user_id' => $this->student->id])->assertSessionHas('error');
        $this->actingAs($this->student)->get(route('student.achievements'))->assertOk()->assertSee('Class Helper')->assertSee('Hat Trick');
        $this->actingAs($this->admin)->delete(route('admin.gamification.badges.revoke', [$helper, $this->student]))->assertRedirect();
        $this->assertFalse($this->student->fresh()->badges()->whereKey($helper->id)->exists());

        // Other organizations' badges and staff can't be targeted; teachers can't manage.
        $otherOrg = Organization::create(['name' => 'Other', 'status' => 'active']);
        $foreign = Badge::create(['organization_id' => $otherOrg->id, 'name' => 'Foreign', 'criteria' => 'manual']);
        $this->actingAs($this->admin)->get(route('admin.gamification.badges.edit', $foreign))->assertNotFound();
        $this->actingAs($this->admin)->post(route('admin.gamification.badges.award', $helper), ['user_id' => $this->teacher->id])->assertSessionHasErrors('user_id');
        $this->actingAs($this->teacher)->get(route('admin.gamification.badges'))->assertRedirect();
    }

    /* ---------- Rewards ---------- */

    public function test_reward_redeem_approve_and_decline(): void
    {
        $this->game()->adjust($this->student, 300, 'Starting balance', $this->admin);
        $this->actingAs($this->admin)->post(route('admin.gamification.rewards.store'), [
            'title' => 'Deadline extension', 'cost' => 120, 'stock' => 2, 'icon' => '⏳', 'is_active' => 1,
        ])->assertRedirect();
        $reward = Reward::firstOrFail();

        $this->actingAs($this->student)->get(route('student.rewards'))->assertOk()->assertSee('Deadline extension')->assertSee('300');
        $this->actingAs($this->student)->post(route('student.rewards.redeem', $reward), ['note' => 'For the essay'])->assertRedirect();
        $this->assertSame(180, $this->student->fresh()->pointsBalance());
        $this->assertSame(300, $this->points($this->student)); // earned total unchanged
        $this->assertSame(1, $reward->fresh()->stock);
        $this->assertSame(['reward_request'], $this->types($this->admin));

        // Not enough points left for a second… after another redemption.
        $this->actingAs($this->student)->post(route('student.rewards.redeem', $reward));
        $this->assertSame(60, $this->student->fresh()->pointsBalance());
        $this->assertSame(0, $reward->fresh()->stock);
        $this->actingAs($this->student)->post(route('student.rewards.redeem', $reward))->assertSessionHasErrors('reward');

        [$first, $second] = RewardRedemption::orderBy('id')->get()->all();
        $this->actingAs($this->admin)->post(route('admin.gamification.redemptions.handle', $first), ['decision' => 'approve', 'admin_note' => 'Granted till Monday'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.gamification.redemptions.handle', $second), ['decision' => 'reject'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.gamification.redemptions.handle', $second), ['decision' => 'approve'])->assertSessionHasErrors('redemption');

        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame(180, $this->student->fresh()->pointsBalance()); // 120 back
        $this->assertSame(1, $reward->fresh()->stock);
        $this->assertSame(2, $this->student->fresh()->notifications()->where('data->type', 'reward_update')->count());
        Mail::assertSent(\App\Mail\NotificationMail::class, fn ($m) => $m->hasTo($this->student->email));

        $this->actingAs($this->student)->get(route('student.rewards'))->assertOk()->assertSee('Approved')->assertSee('Declined')->assertSee('Granted till Monday');
        $this->actingAs($this->admin)->get(route('admin.gamification.redemptions', ['status' => 'all']))->assertOk()->assertSee('For the essay');

        // Inactive rewards and other organizations' rewards can't be redeemed.
        $reward->update(['is_active' => false]);
        $this->actingAs($this->student)->post(route('student.rewards.redeem', $reward))->assertSessionHasErrors('reward');
    }

    /* ---------- Admin settings ---------- */

    public function test_admin_changes_point_values_levels_and_adjusts(): void
    {
        $levels = [['name' => 'Seed', 'min' => 50], ['name' => 'Sprout', 'min' => 20], ['name' => '', 'min' => 999], ['name' => 'Tree', 'min' => 300]];
        $points = array_map(fn () => 1, config('lms.gamification.points'));
        $points['lesson_completed'] = 7;

        $this->actingAs($this->admin)->put(route('admin.gamification.settings.update'), [
            'enabled' => 1, 'show_leaderboard' => 0, 'forum_daily_cap' => 4, 'points' => $points, 'levels' => $levels,
        ])->assertSessionHasNoErrors();

        $s = $this->org->fresh()->gamificationSettings();
        $this->assertSame([[0, 'Sprout'], [50, 'Seed'], [300, 'Tree']], $s['levels']); // sorted, empty row dropped, first at 0
        $this->assertFalse($s['show_leaderboard']);
        $this->student->unsetRelation('organization');
        $this->makeLesson($this->course, ['title' => 'Keeps the course open', 'is_published' => true]);
        $this->completeLessons(1);
        $this->assertSame(7, $this->points($this->student));

        $this->actingAs($this->admin)->put(route('admin.gamification.settings.update'), ['forum_daily_cap' => -1, 'points' => ['lesson_completed' => 'x'], 'levels' => [['name' => 'Only', 'min' => 0]]])
            ->assertSessionHasErrors(['forum_daily_cap', 'points.lesson_completed']);

        // Give and take points; lifetime total never below zero.
        $this->actingAs($this->admin)->post(route('admin.gamification.points.adjust'), ['user_id' => $this->student->id, 'points' => 50, 'reason' => 'Science fair'])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.gamification.points.adjust'), ['user_id' => $this->student->id, 'points' => -500, 'reason' => 'Correction'])->assertSessionHas('success');
        $this->assertSame(0, $this->points($this->student));
        $this->actingAs($this->admin)->post(route('admin.gamification.points.adjust'), ['user_id' => $this->student->id, 'points' => 0, 'reason' => 'x'])->assertSessionHasErrors('points');
        $this->actingAs($this->student)->get(route('student.achievements'))->assertOk()->assertSee('Science fair')->assertSee('Correction');
    }

    public function test_backfill_awards_history_once_without_notifications(): void
    {
        $this->settings(['enabled' => false]);
        $this->completeLessons(2);
        Enrollment::where('user_id', $this->student->id)->update(['status' => 'completed', 'completed_at' => now()]);
        $this->assertSame(0, $this->points($this->student));

        $this->settings(['enabled' => true]);
        $this->artisan('lms:gamification-backfill')->expectsOutputToContain('Demo School')->assertSuccessful();
        $this->assertSame(2 * 10 + 100, $this->points($this->student));
        $this->assertTrue($this->student->fresh()->badges()->where('key', 'course_finisher')->exists());
        // (Finishing the course sent a certificate notification; backfill itself sends none.)
        $this->assertSame([], array_values(array_intersect($this->types($this->student), ['badge_earned', 'level_up'])));

        $this->artisan('lms:gamification-backfill')->assertSuccessful();
        $this->assertSame(120, $this->points($this->student));
    }

    public function test_pages_render_for_every_role(): void
    {
        $this->completeLessons(2);
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertSee('Level 2')->assertSee(route('student.achievements'));
        $this->actingAs($this->student)->get(route('student.achievements'))->assertOk()->assertSee('Learner')->assertSee('First Steps')->assertSee('Completed a lesson');
        $this->actingAs($this->admin)->get(route('admin.gamification.settings'))->assertOk()->assertSee('Turn on gamification');
        $this->actingAs($this->admin)->get(route('admin.gamification.rewards'))->assertOk()->assertSee('Add a reward');
        $this->actingAs($this->admin)->get(route('admin.gamification.redemptions'))->assertOk()->assertSee('No requests waiting');
        $this->actingAs($this->admin)->get(route('admin.gamification.badges.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk()->assertSee(route('admin.gamification.settings'));
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertOk()->assertSee(route('leaderboard'));
        $this->actingAs($this->teacher)->get(route('admin.gamification.settings'))->assertRedirect();
    }
}
