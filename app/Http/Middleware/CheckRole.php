<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        if (!auth()->check()) {
            return redirect()->route('login');
        }

        $user = auth()->user();

        // Check if user has required role
        if (in_array($user->role, $roles)) {
            return $next($request);
        }

        // Redirect based on user role
        return $this->redirectBasedOnRole($user->role);
    }

    private function redirectBasedOnRole($role)
    {
        return match($role) {
            'super_admin' => redirect()->route('superadmin.dashboard'),
            'org_admin' => redirect()->route('admin.dashboard'),
            'teacher' => redirect()->route('teacher.dashboard'),
            'student' => redirect()->route('student.dashboard'),
            default => redirect()->route('login'),
        };
    }
}
