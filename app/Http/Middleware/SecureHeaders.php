<?php

namespace App\Http\Middleware;

use App\Services\PlatformSettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser security headers on every page, and (when "Always use HTTPS" is on in System Settings)
 * a redirect to https, HSTS and secure-only cookies. (Phase 14.1)
 */
class SecureHeaders
{
    public function __construct(private PlatformSettings $settings)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Never on APP_ENV=local, so a developer's own computer (http://127.0.0.1) keeps working.
        $https = (bool) $this->settings->get('force_https') && ! app()->environment('local');
        // Behind a proxy / load balancer (Cloudflare, cPanel), the proxy tells us the visitor used https.
        $secure = $request->isSecure() || strtolower((string) $request->header('X-Forwarded-Proto')) === 'https';

        if ($https) {
            if (! $secure && in_array($request->method(), ['GET', 'HEAD'], true)) {
                return redirect()->to('https://' . $request->getHttpHost() . $request->getRequestUri(), 301);
            }
            URL::forceScheme('https');
            config(['session.secure' => true]);
        }

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $headers->set('Permissions-Policy', 'geolocation=(), microphone=(), camera=()', false);
        if ($https && $secure) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000', false);
        }

        return $response;
    }
}
