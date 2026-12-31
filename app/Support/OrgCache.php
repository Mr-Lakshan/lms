<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Per-organization cache for heavy numbers (dashboard, analytics). Works with any cache store
 * (file, database, Redis). Every change to an organization's users, courses, enrollments,
 * attempts, submissions, certificates or payments moves its "version" on, so cached numbers
 * are never out of date; the TTL is only a safety net. (Phase 14.2)
 */
class OrgCache
{
    public const TTL = 600; // seconds

    /** @var array<int, int|null> course id => organization id, for this request */
    private static array $courseOrg = [];

    public static function version(int $orgId): int
    {
        return (int) Cache::get("org:{$orgId}:v", 1);
    }

    public static function bump(?int $orgId): void
    {
        if (! $orgId) {
            return;
        }
        try {
            Cache::add("org:{$orgId}:v", 1, now()->addDays(30));
            Cache::increment("org:{$orgId}:v");
        } catch (\Throwable $e) {
            report($e); // a cache problem must never break saving data
        }
    }

    public static function remember(int $orgId, string $key, Closure $callback, int $ttl = self::TTL): mixed
    {
        return Cache::remember('org:' . $orgId . ':v' . self::version($orgId) . ':' . $key, $ttl, $callback);
    }

    public static function forCourse(?int $courseId): ?int
    {
        if (! $courseId) {
            return null;
        }

        return self::$courseOrg[$courseId] ??= DB::table('courses')->where('id', $courseId)->value('organization_id');
    }

    public static function forQuiz(?int $quizId): ?int
    {
        return $quizId ? self::forCourse(DB::table('quizzes')->where('id', $quizId)->value('course_id')) : null;
    }
}
