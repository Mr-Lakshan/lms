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
        // Set by the cookie notice's OK button in the browser (Phase 14.1), so it isn't encrypted.
        $middleware->encryptCookies(except: ['lms_cookies_ok']);

        // Phase 12: organization custom domains, then language for the request.
        // Phase 14.1: security headers, optional "always use HTTPS" (runs first).
        $middleware->web(prepend: [
            \App\Http\Middleware\SecureHeaders::class,
            // Phase 15: page filters in the address are single values.
            \App\Http\Middleware\NormalizeQueryInput::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\ResolveOrganizationDomain::class,
            \App\Http\Middleware\ApplyRegionalSettings::class,
            // Phase 15: turned-off accounts / organizations are signed out.
            \App\Http\Middleware\EnsureAccountIsActive::class,
            // Phase 14.1: organizations can require two-factor sign-in.
            \App\Http\Middleware\RequireTwoFactor::class,
            // Phase 15: the web updater is for signed-in super admins only.
            \App\Http\Middleware\ProtectUpdater::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
