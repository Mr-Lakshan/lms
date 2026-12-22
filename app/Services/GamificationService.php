<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\Organization;
use App\Models\PointTransaction;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Notifications\BadgeEarnedNotification;
use App\Notifications\LevelUpNotification;
use App\Notifications\RewardRequestNotification;
use App\Notifications\RewardUpdateNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Phase 13.1 Gamification: points, levels, badges, leaderboard and rewards.
 *
 * Only active students in organizations with gamification switched on earn anything.
 * Every award is written once to point_transactions (unique per user + action + subject),
 * so calling award() again for the same lesson/quiz/course is harmless.
 */
class GamificationService
{
    /** Actions that count as learning activity for the daily streak. */
    private const ACTIVITY = ['lesson_completed', 'quiz_passed', 'assignment_on_time', 'course_completed', 'forum_post', 'forum_answer', 'live_class_attended'];

    private int $depth = 0;

    /** Set false while backfilling history: no notifications. */
    public bool $notify = true;

    /* ---------------- Who takes part ---------------- */

    public function participates(?User $user): bool
    {
        return $user !== null
            && $user->role === 'student'
            && $user->is_active
            && $user->organization
            && $user->organization->gamificationEnabled();
    }

    public function settings(Organization $organization): array
    {
        return $organization->gamificationSettings();
    }

    /* ---------------- Points ---------------- */

    /**
     * Give points for something the student did. Returns null when nothing was awarded
     * (not a participant, or this exact thing was already rewarded).
     */
    public function award(User $user, string $action, ?Model $subject = null, ?int $courseId = null, ?int $points = null, ?string $description = null, ?User $by = null, ?Carbon $at = null): ?PointTransaction
    {
        if (! $this->participates($user)) {
            return null;
        }

        $settings = $this->settings($user->organization);
        $points ??= (int) ($settings['points'][$action] ?? 0);

        // Forum posts: only so many points a day.
        if ($action === 'forum_post' && $points > 0) {
            $today = PointTransaction::where('user_id', $user->id)->where('action', 'forum_post')
                ->where('created_at', '>=', ($at ?? now())->copy()->startOfDay())->sum('points');
            $points = max(0, min($points, (int) $settings['forum_daily_cap'] - (int) $today));
        }

        $levelBefore = $this->level((int) $user->points, $settings);

        $tx = DB::transaction(function () use ($user, $action, $subject, $courseId, $points, $description, $by, $at) {
            $inserted = DB::table('point_transactions')->insertOrIgnore([
                'user_id' => $user->id,
                'organization_id' => $user->organization_id,
                'course_id' => $courseId,
                'action' => $action,
                'points' => $points,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'description' => $description,
                'awarded_by' => $by?->id,
                'created_at' => $at ?? now(),
            ]);
            if (! $inserted) {
                return null;
            }

            if (! in_array($action, PointTransaction::SPENDING, true) && $points !== 0) {
                // Lifetime points never drop below zero.
                // Unsigned column: compare before subtracting (MySQL rejects a negative intermediate).
                $n = abs((int) $points);
                DB::table('users')->where('id', $user->id)->update([
                    'points' => $points > 0
                        ? DB::raw('points + ' . $n)
                        : DB::raw('CASE WHEN points < ' . $n . ' THEN 0 ELSE points - ' . $n . ' END'),
                ]);
            }

            return PointTransaction::where('user_id', $user->id)->where('action', $action)
                ->where('subject_type', $subject?->getMorphClass())->where('subject_id', $subject?->getKey())
                ->latest('id')->first();
        });

        if (! $tx) {
            return null;
        }

        $user->points = (int) DB::table('users')->where('id', $user->id)->value('points');

        if (in_array($action, self::ACTIVITY, true)) {
            $this->recordActivity($user, $at);
        }

        $levelAfter = $this->level($user->points, $settings);
        if ($this->notify && $levelAfter['index'] > $levelBefore['index']) {
            $user->notify(new LevelUpNotification($levelAfter['name'], $levelAfter['number']));
        }

        $this->evaluateBadges($user);

        return $tx;
    }

    /** Undo an award (e.g. attendance changed to absent). Returns the points taken back. */
    public function revoke(User $user, string $action, Model $subject): int
    {
        $tx = PointTransaction::where('user_id', $user->id)->where('action', $action)
            ->where('subject_type', $subject->getMorphClass())->where('subject_id', $subject->getKey())->first();
        if (! $tx) {
            return 0;
        }

        DB::transaction(function () use ($tx, $user) {
            $tx->delete();
            if ($tx->points > 0) {
                DB::table('users')->where('id', $user->id)->update([
                    'points' => DB::raw('CASE WHEN points < ' . (int) $tx->points . ' THEN 0 ELSE points - ' . (int) $tx->points . ' END'),
                ]);
            }
        });
        $user->points = (int) DB::table('users')->where('id', $user->id)->value('points');

        return (int) $tx->points;
    }

    /** Staff bonus or correction. Negative points lower the student's total. */
    public function adjust(User $student, int $points, string $reason, User $by): ?PointTransaction
    {
        return $this->award($student, 'manual', null, null, $points, $reason, $by);
    }

    /** Days in a row with learning activity, in the student's own timezone. */
    public function recordActivity(User $user, ?Carbon $at = null): void
    {
        $tz = $user->timezone ?: $user->organization?->timezone ?: config('lms.display.timezone') ?: config('app.timezone');
        $today = ($at ?? now())->copy()->setTimezone($tz)->toDateString();
        $last = $user->last_active_on?->toDateString();

        if ($last === $today) {
            return;
        }
        if ($last !== null && $last > $today) {
            return; // backfilling older history
        }

        $yesterday = Carbon::parse($today)->subDay()->toDateString();
        $streak = $last === $yesterday ? (int) $user->streak_days + 1 : 1;

        $user->forceFill([
            'last_active_on' => $today,
            'streak_days' => $streak,
            'best_streak' => max((int) $user->best_streak, $streak),
        ])->saveQuietly();
    }

    /** Streak shown to the student: 0 once a whole day has been missed. */
    public function currentStreak(User $user): int
    {
        if (! $user->last_active_on) {
            return 0;
        }
        $tz = $user->timezone ?: $user->organization?->timezone ?: config('lms.display.timezone') ?: config('app.timezone');
        $yesterday = now()->setTimezone($tz)->subDay()->toDateString();

        return $user->last_active_on->toDateString() >= $yesterday ? (int) $user->streak_days : 0;
    }

    /* ---------------- Levels ---------------- */

    /** Level for a points total: number, name, progress to the next one. */
    public function level(int $points, array $settings): array
    {
        $levels = collect($settings['levels'])->map(fn ($l) => [(int) $l[0], (string) $l[1]])->sortBy(0)->values();
        $index = 0;
        foreach ($levels as $i => [$min]) {
            if ($points >= $min) {
                $index = $i;
            }
        }
        [$min, $name] = $levels[$index];
        $next = $levels[$index + 1] ?? null;

        return [
            'index' => $index,
            'number' => $index + 1,
            'name' => $name,
            'min' => $min,
            'next_min' => $next[0] ?? null,
            'next_name' => $next[1] ?? null,
            'to_next' => $next ? max(0, $next[0] - $points) : 0,
            'progress' => $next ? (int) floor(($points - $min) / max(1, $next[0] - $min) * 100) : 100,
            'total' => $levels->count(),
        ];
    }

    /* ---------------- Badges ---------------- */

    /** Built-in badges for an organization, created once. */
    public function ensureDefaultBadges(Organization $organization): void
    {
        $raw = $organization->gamification ?? [];
        if (! empty($raw['badges_seeded'])) {
            return;
        }

        foreach (Badge::DEFAULTS as $i => [$key, $name, $description, $icon, $color, $criteria, $threshold, $reward]) {
            Badge::firstOrCreate(
                ['organization_id' => $organization->id, 'key' => $key],
                compact('name', 'description', 'icon', 'color', 'criteria', 'threshold') + ['points_reward' => $reward, 'sort' => $i, 'is_active' => true]
            );
        }

        $raw['badges_seeded'] = true;
        $organization->forceFill(['gamification' => $raw])->saveQuietly();
    }

    /** Numbers each automatic badge is measured against. */
    public function stats(User $user): array
    {
        $counts = PointTransaction::where('user_id', $user->id)
            ->whereIn('action', array_values(Badge::COUNTS_ACTION))
            ->selectRaw('action, COUNT(*) as total')->groupBy('action')->pluck('total', 'action');

        $stats = [];
        foreach (Badge::COUNTS_ACTION as $criteria => $action) {
            $stats[$criteria] = (int) ($counts[$action] ?? 0);
        }
        $stats['streak_days'] = (int) $user->best_streak;
        $stats['points'] = (int) $user->points;

        return $stats;
    }

    /** Give every automatic badge the student now qualifies for. */
    public function evaluateBadges(User $user): Collection
    {
        if ($this->depth > 3 || ! $this->participates($user)) {
            return collect();
        }
        $this->depth++;

        try {
            $this->ensureDefaultBadges($user->organization);
            $user->refresh();
            $stats = $this->stats($user);
            $owned = DB::table('user_badges')->where('user_id', $user->id)->pluck('badge_id')->all();

            $earned = Badge::where('organization_id', $user->organization_id)
                ->where('is_active', true)->where('criteria', '!=', 'manual')
                ->whereNotIn('id', $owned)->orderBy('sort')->get()
                ->filter(fn (Badge $b) => ($stats[$b->criteria] ?? 0) >= max(1, (int) $b->threshold));

            foreach ($earned as $badge) {
                $this->giveBadge($user, $badge);
            }

            return $earned->values();
        } finally {
            $this->depth--;
        }
    }

    /** Award a badge (automatic or by staff). False if the student already has it. */
    public function giveBadge(User $user, Badge $badge, ?User $by = null, ?string $note = null): bool
    {
        $inserted = DB::table('user_badges')->insertOrIgnore([
            'user_id' => $user->id, 'badge_id' => $badge->id, 'awarded_at' => now(),
            'awarded_by' => $by?->id, 'note' => $note,
        ]);
        if (! $inserted) {
            return false;
        }

        if ($this->notify) {
            $user->notify(new BadgeEarnedNotification($badge));
        }
        if ($badge->points_reward > 0) {
            $this->award($user, 'badge', $badge, null, $badge->points_reward, 'Bonus for the "' . $badge->name . '" badge');
        }

        return true;
    }

    /** Progress towards each badge for the achievements page. */
    public function badgeProgress(User $user): Collection
    {
        $this->ensureDefaultBadges($user->organization);
        $stats = $this->stats($user);
        $owned = DB::table('user_badges')->where('user_id', $user->id)->pluck('awarded_at', 'badge_id');

        return Badge::where('organization_id', $user->organization_id)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $owned->keys()))
            ->orderBy('sort')->orderBy('id')->get()
            ->map(function (Badge $b) use ($stats, $owned) {
                $target = max(1, (int) $b->threshold);
                $current = $b->isAutomatic() ? min($target, $stats[$b->criteria] ?? 0) : 0;

                return [
                    'badge' => $b,
                    'earned_at' => isset($owned[$b->id]) ? Carbon::parse($owned[$b->id]) : null,
                    'current' => $current,
                    'target' => $target,
                    'percent' => $b->isAutomatic() ? (int) floor($current / $target * 100) : 0,
                ];
            })
            ->sortBy(fn ($r) => $r['earned_at'] ? 0 : 1)->values();
    }

    /* ---------------- Leaderboard ---------------- */

    /**
     * Ranked students. $period: week | month | all. $courseId limits to points earned in one course.
     * Returns rows of [rank, user, points].
     */
    public function leaderboard(Organization $organization, string $period = 'all', ?int $courseId = null, int $limit = 20): Collection
    {
        return $this->rankingQuery($organization, $period, $courseId)->limit($limit)->get()
            ->values()->map(fn ($row, $i) => ['rank' => $i + 1, 'user' => $row, 'points' => (int) $row->period_points]);
    }

    /** One student's place in the same ranking (null = no points yet). */
    public function rankOf(User $user, string $period = 'all', ?int $courseId = null): ?array
    {
        $all = $this->rankingQuery($user->organization, $period, $courseId)->get(['users.id']);
        $pos = $all->search(fn ($row) => $row->id === $user->id);

        return $pos === false ? null : ['rank' => $pos + 1, 'points' => (int) $all[$pos]->period_points, 'of' => $all->count()];
    }

    private function rankingQuery(Organization $organization, string $period, ?int $courseId)
    {
        $since = match ($period) {
            'week' => now()->startOfWeek(),
            'month' => now()->startOfMonth(),
            default => null,
        };

        $sum = PointTransaction::query()
            ->selectRaw('user_id, SUM(points) as period_points, MAX(id) as last_tx')
            ->where('organization_id', $organization->id)
            ->earning()
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->when($courseId, fn ($q) => $q->where('course_id', $courseId))
            ->groupBy('user_id');

        return User::query()
            ->joinSub($sum, 'p', 'p.user_id', '=', 'users.id')
            ->where('users.organization_id', $organization->id)
            ->where('users.role', 'student')
            ->where('users.is_active', true)
            ->where('p.period_points', '>', 0)
            ->select('users.id', 'users.name', 'users.points', 'users.avatar', 'p.period_points')
            ->orderByDesc('p.period_points')
            ->orderBy('p.last_tx'); // ties: whoever got there first
    }

    /* ---------------- Rewards ---------------- */

    public function redeem(User $user, Reward $reward, ?string $note = null): RewardRedemption
    {
        if (! $this->participates($user) || $reward->organization_id !== $user->organization_id) {
            abort(403);
        }

        $redemption = DB::transaction(function () use ($user, $reward, $note) {
            $reward = Reward::whereKey($reward->id)->lockForUpdate()->first();
            $balance = (int) PointTransaction::where('user_id', $user->id)->lockForUpdate()->sum('points');

            if (! $reward || ! $reward->is_active) {
                throw ValidationException::withMessages(['reward' => 'This reward is no longer available.']);
            }
            if (! $reward->inStock()) {
                throw ValidationException::withMessages(['reward' => 'This reward is out of stock.']);
            }
            if ($balance < $reward->cost) {
                throw ValidationException::withMessages(['reward' => 'You need ' . number_format($reward->cost - $balance) . ' more points for this reward.']);
            }

            if ($reward->stock !== null) {
                $reward->decrement('stock');
            }

            $redemption = RewardRedemption::create([
                'organization_id' => $user->organization_id, 'reward_id' => $reward->id, 'user_id' => $user->id,
                'reward_title' => $reward->title, 'points' => $reward->cost, 'status' => 'pending', 'note' => $note,
            ]);

            PointTransaction::create([
                'user_id' => $user->id, 'organization_id' => $user->organization_id, 'action' => 'reward_redeemed',
                'points' => -$reward->cost, 'subject_type' => $redemption->getMorphClass(), 'subject_id' => $redemption->id,
                'description' => 'Redeemed: ' . $reward->title,
            ]);

            return $redemption;
        });

        $admins = User::where('organization_id', $user->organization_id)->where('role', 'org_admin')->where('is_active', true)->get();
        Notification::send($admins, new RewardRequestNotification($redemption->load('user')));

        return $redemption;
    }

    public function approve(RewardRedemption $redemption, User $by, ?string $note = null): void
    {
        $this->handle($redemption, 'approved', $by, $note);
    }

    /** Decline: the points go back to the student and the item back into stock. */
    public function reject(RewardRedemption $redemption, User $by, ?string $note = null): void
    {
        $this->handle($redemption, 'rejected', $by, $note);
    }

    private function handle(RewardRedemption $redemption, string $status, User $by, ?string $note): void
    {
        DB::transaction(function () use ($redemption, $status, $by, $note) {
            $locked = RewardRedemption::whereKey($redemption->id)->lockForUpdate()->first();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['redemption' => 'This request has already been handled.']);
            }

            $locked->update(['status' => $status, 'admin_note' => $note, 'handled_by' => $by->id, 'handled_at' => now()]);

            if ($status === 'rejected') {
                PointTransaction::create([
                    'user_id' => $locked->user_id, 'organization_id' => $locked->organization_id, 'action' => 'reward_refund',
                    'points' => $locked->points, 'subject_type' => $locked->getMorphClass(), 'subject_id' => $locked->id,
                    'description' => 'Returned: ' . $locked->reward_title, 'awarded_by' => $by->id,
                ]);
                if ($locked->reward && $locked->reward->stock !== null) {
                    $locked->reward->increment('stock');
                }
            }
            $redemption->setRawAttributes($locked->getAttributes(), true);
        });

        $redemption->user?->notify(new RewardUpdateNotification($redemption));
    }
}
