<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'permission' => \App\Http\Middleware\RequirePermission::class,
        ]);

        // Phase 13.3: payment providers post webhooks without a CSRF token (checked by signature instead).
        $middleware->validateCsrfTokens(except: ['webhooks/payments/*']);

        // Phase 12: organization custom domains, then language for the request.
        $middleware->web(append: [
            \App\Http\Middleware\ResolveOrganizationDomain::class,
            \App\Http\Middleware\ApplyRegionalSettings::class,
            // Phase 14.1: organizations can require two-factor sign-in.
            \App\Http\Middleware\RequireTwoFactor::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
