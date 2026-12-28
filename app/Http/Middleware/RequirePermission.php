<?php

namespace App\Http\Middleware;

use App\Support\StaffPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** route ->middleware('permission:grading'): org admins pass, teachers need the permission in their staff role. */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless(StaffPermissions::allows($request->user(), $permission), 403,
            __('Your role doesn\'t allow this (:permission). Ask an administrator if you need it.', ['permission' => StaffPermissions::PERMISSIONS[$permission][0] ?? $permission]));

        return $next($request);
    }
}
