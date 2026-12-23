<?php

namespace App\Ai;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Recommended for you": courses of the student's organization they haven't joined.
 *
 * Candidates are picked by simple rules (shared tags, the next level, same teacher, popularity).
 * When AI is available it chooses the best few and writes a personal reason; otherwise the rule
 * reasons are shown. Results are cached per student for 12 hours (until their courses change).
 */
class CourseRecommender
{
    private const LEVELS = ['beginner' => 1, 'intermediate' => 2, 'advanced' => 3];

    public function __construct(private AiService $ai)
    {
    }

    public function available(User $user): bool
    {
        return $user->organization !== null && ($this->ai->settings($user->organization)['features']['recommendations'] ?? false);
    }

    /** @return Collection<int, array{course: Course, reason: string, ai: bool}> */
    public function forStudent(User $user, int $limit = 3): Collection
    {
        if (! $this->available($user)) {
            return collect();
        }

        $enrollments = Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])
            ->whereHas('course')->with('course:id,title,level,tags,teacher_id')->get();

        $candidates = $this->candidates($user, $enrollments);
        if ($candidates->isEmpty()) {
            return collect();
        }

        $signature = md5($enrollments->map(fn ($e) => $e->course_id . $e->status)->sort()->implode(',') . '|' . $candidates->pluck('course.id')->implode(','));
        $key = "lms.recommendations.{$user->id}.{$signature}";

        $picked = Cache::get($key);
        if ($picked === null) {
            [$picked, $ttl] = $this->pick($user, $enrollments, $candidates, $limit);
            Cache::put($key, $picked, $ttl);
        }

        $byId = $candidates->keyBy(fn ($c) => $c['course']->id);

        return collect($picked)
            ->filter(fn ($p) => $byId->has($p['id']))
            ->map(fn ($p) => ['course' => $byId[$p['id']]['course'], 'reason' => $p['reason'], 'ai' => $p['ai']])
            ->take($limit)->values();
    }

    /** Scored candidates (best first) with a rule-based reason. */
    private function candidates(User $user, Collection $enrollments): Collection
    {
        $mine = $enrollments->pluck('course');
        $myTags = $mine->flatMap(fn ($c) => $this->tags($c))->countBy();
        $myTeachers = $mine->pluck('teacher_id')->unique();

        $courses = Course::where('organization_id', $user->organization_id)
            ->where('status', 'published')
            ->whereNotIn('id', Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])->pluck('course_id'))
            ->withCount(['enrollments' => fn ($q) => $q->whereIn('status', ['active', 'completed'])])
            ->latest()->limit(200)->get();

        return $courses->map(function (Course $course) use ($mine, $myTags, $myTeachers, $enrollments) {
            $score = log(1 + $course->enrollments_count, 2) * 0.6;
            $reason = $course->enrollments_count >= 3 ? 'Popular with other students' : 'A course you haven\'t tried yet';

            $tags = $this->tags($course);
            $shared = collect($tags)->filter(fn ($t) => $myTags->has($t));
            if ($shared->isNotEmpty()) {
                $score += 3 * $shared->count();
                $related = $mine->first(fn ($c) => array_intersect($this->tags($c), $tags));
                $reason = 'Builds on "' . $related->title . '"';

                // Next level up after a completed related course.
                $done = $enrollments->first(fn ($e) => $e->status === 'completed' && array_intersect($this->tags($e->course), $tags)
                    && (self::LEVELS[$course->level] ?? 0) === (self::LEVELS[$e->course->level] ?? 0) + 1);
                if ($done) {
                    $score += 2;
                    $reason = 'The next level after "' . $done->course->title . '"';
                }
            } elseif ($myTeachers->contains($course->teacher_id)) {
                $score += 1;
                $reason = 'From a teacher you already learn with';
            } elseif ($mine->isEmpty() && $course->level === 'beginner') {
                $score += 1;
                $reason = 'A good place to start';
            }
            if ($course->created_at?->gt(now()->subDays(30))) {
                $score += 0.5;
                if ($shared->isEmpty() && $course->enrollments_count < 3) {
                    $reason = 'New course';
                }
            }

            return ['course' => $course, 'score' => $score, 'reason' => $reason];
        })->sortByDesc('score')->values();
    }

    /** @return array{0: array, 1: \DateTimeInterface} chosen [id, reason, ai] and how long to cache them */
    private function pick(User $user, Collection $enrollments, Collection $candidates, int $limit): array
    {
        $rules = $candidates->take($limit)->map(fn ($c) => ['id' => $c['course']->id, 'reason' => $c['reason'], 'ai' => false])->all();

        if ($candidates->count() <= 1 || ! $this->ai->enabled($user->organization, 'recommendations')) {
            return [$rules, now()->addHours(12)];
        }

        $pool = $candidates->take(10);
        $describe = fn (Course $c) => '- id ' . $c->id . ': "' . $c->title . '" (' . $c->level . ')'
            . ($this->tags($c) ? ', topics: ' . implode(', ', $this->tags($c)) : '')
            . ($c->description ? ' — ' . Str::limit(trim(strip_tags($c->description)), 160) : '');

        $history = $enrollments->isEmpty() ? '(no courses yet)'
            : $enrollments->map(fn ($e) => '- "' . $e->course->title . '" (' . $e->course->level . ', ' . ($e->status === 'completed' ? 'completed' : (int) $e->progress_percentage . '% done') . ')')->implode("\n");

        $system = 'You recommend online courses to a student. Choose only from the listed courses. '
            . 'For each pick write one short, friendly reason (max 15 words) addressed to the student ("you"), based on what they have studied. '
            . 'Reply with JSON only: {"recommendations": [{"id": number, "reason": "..."}]}';
        $prompt = "Courses the student has taken:\n{$history}\n\nCourses they can join:\n" . $pool->map(fn ($c) => $describe($c['course']))->implode("\n")
            . "\n\nPick the {$limit} best courses for this student, best first.";

        try {
            // Short timeout: this runs while the dashboard loads.
            $data = AiClient::decodeJson($this->ai->ask($user->organization, $user, 'recommendations', $system, [['role' => 'user', 'content' => $prompt]], 400, true, 10));
        } catch (AiException) {
            return [$rules, now()->addMinutes(30)];
        }

        $allowed = $pool->pluck('course.id')->all();
        $picked = collect($data['recommendations'] ?? [])
            ->filter(fn ($r) => is_array($r) && in_array((int) ($r['id'] ?? 0), $allowed, true) && trim((string) ($r['reason'] ?? '')) !== '')
            ->unique(fn ($r) => (int) $r['id'])
            ->map(fn ($r) => ['id' => (int) $r['id'], 'reason' => Str::limit(trim($r['reason']), 120), 'ai' => true])
            ->take($limit)->values()->all();

        return $picked ? [$picked, now()->addHours(12)] : [$rules, now()->addMinutes(30)];
    }

    private function tags(?Course $course): array
    {
        $tags = $course?->tags;
        if (is_string($tags)) {
            $tags = json_decode($tags, true) ?: explode(',', $tags);
        }

        return collect((array) $tags)->map(fn ($t) => Str::lower(trim((string) $t)))->filter()->unique()->values()->all();
    }
}
