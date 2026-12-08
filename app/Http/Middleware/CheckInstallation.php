<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class CheckInstallation
{
    public function handle(Request $request, Closure $next)
    {
        // Check if already installed
        if (File::exists(storage_path('installed')) && !$request->is('install*')) {
            return $next($request);
        }

        // If not installed, redirect to installation
        if (!File::exists(storage_path('installed')) && !$request->is('install*')) {
            return redirect()->route('install.welcome');
        }

        return $next($request);
    }
}