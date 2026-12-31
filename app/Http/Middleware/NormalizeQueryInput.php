<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 15: page filters (search, sort, status, dates...) are single values. A hand-made link like
 * ?q[]=x turned them into lists and broke some pages with an error. Lists in the address of a
 * page (GET) are dropped here, except for the names below.
 */
class NormalizeQueryInput
{
    /** Query names that may legitimately be lists (none yet). */
    public const LIST_KEYS = [];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            foreach ($request->query->all() as $key => $value) {
                if (is_array($value) && ! in_array($key, self::LIST_KEYS, true)) {
                    $request->query->remove($key);
                }
            }
        }

        return $next($request);
    }
}
