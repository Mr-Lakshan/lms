<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/** What System Settings → Performance shows about the server set-up (Phase 14.2). */
class PerformanceStatus
{
    /** @return array<int, array{label: string, value: string, ok: bool|null, tip: ?string}> */
    public static function checks(): array
    {
        $cacheStore = (string) config('cache.default');
        $session = (string) config('session.driver');
        $redisAvailable = extension_loaded('redis') || class_exists(\Predis\Client::class);
        $opcache = function_exists('opcache_get_status') ? (@opcache_get_status(false) ?: null) : null;

        $rows = [
            [
                'label' => 'Cache store',
                'value' => $cacheStore . (self::cacheWorks() ? '' : ' (not working!)'),
                'ok' => in_array($cacheStore, ['redis', 'memcached'], true) ? true : ($cacheStore === 'array' ? false : null),
                'tip' => in_array($cacheStore, ['redis', 'memcached'], true) ? null : 'Redis is fastest. Set CACHE_STORE=redis in .env when Redis is available.',
            ],
            [
                'label' => 'Sessions',
                'value' => $session,
                'ok' => in_array($session, ['redis', 'memcached'], true) ? true : null,
                'tip' => in_array($session, ['redis', 'memcached'], true) ? null : 'SESSION_DRIVER=redis takes load off the database on busy sites.',
            ],
            [
                'label' => 'Redis',
                'value' => ! $redisAvailable ? 'PHP can\'t talk to Redis (no phpredis extension or predis package)' : self::redisStatus(),
                'ok' => $redisAvailable && self::redisStatus() === 'Connected' ? true : null,
                'tip' => $redisAvailable ? null : 'Ask your host for the PHP "redis" extension, or run: composer require predis/predis (then REDIS_CLIENT=predis).',
            ],
            [
                'label' => 'OPcache (PHP code cache)',
                'value' => $opcache && ($opcache['opcache_enabled'] ?? false) ? 'On' : 'Off',
                'ok' => (bool) ($opcache['opcache_enabled'] ?? false),
                'tip' => ($opcache['opcache_enabled'] ?? false) ? null : 'Turn on opcache.enable=1 in php.ini: PHP runs 2–3× faster.',
            ],
            [
                'label' => 'Config & routes cached',
                'value' => (app()->configurationIsCached() ? 'config ✓' : 'config ✗') . ' · ' . (app()->routesAreCached() ? 'routes ✓' : 'routes ✗'),
                'ok' => app()->configurationIsCached() && app()->routesAreCached(),
                'tip' => app()->configurationIsCached() && app()->routesAreCached() ? null : 'Run "php artisan optimize" after every update (and "php artisan optimize:clear" before changing .env).',
            ],
            [
                'label' => 'Debug mode',
                'value' => config('app.debug') ? 'On' : 'Off',
                'ok' => ! config('app.debug'),
                'tip' => config('app.debug') ? 'Set APP_DEBUG=false on a live site: it is slower and shows error details to visitors.' : null,
            ],
            [
                'label' => 'Queue',
                'value' => (string) config('queue.default'),
                'ok' => null,
                'tip' => null,
            ],
        ];

        return $rows;
    }

    private static function cacheWorks(): bool
    {
        try {
            Cache::put('lms:perf-check', 'ok', 10);

            return Cache::get('lms:perf-check') === 'ok';
        } catch (\Throwable) {
            return false;
        }
    }

    private static ?string $redis = null;

    private static function redisStatus(): string
    {
        if (self::$redis !== null) {
            return self::$redis;
        }
        try {
            config(['database.redis.options.read_timeout' => 1, 'database.redis.default.timeout' => 1]);
            Redis::connection()->ping();

            return self::$redis = 'Connected';
        } catch (\Throwable $e) {
            return self::$redis = 'Not reachable (' . \Illuminate\Support\Str::limit($e->getMessage(), 80) . ')';
        }
    }
}
