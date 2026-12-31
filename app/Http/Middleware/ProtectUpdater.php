<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 15 security fix: the web updater (/update, from the installer package) can run
 * migrations and seeders. Only a signed-in super admin may open it; everyone else gets 404.
 */
class ProtectUpdater
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('update', 'update/*') && $request->user()?->role !== 'super_admin') {
            abort(404);
        }

        return $next($request);
    }
}
