<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Custom domains: when a request arrives on a domain an organization has set up
 * (Settings → Custom domain), the login page and emails use that organization's
 * name, logo and colours, and only its members can sign in there.
 * The first request through the domain also marks it as working.
 */
class ResolveOrganizationDomain
{
    public function handle(Request $request, Closure $next)
    {
        $host = strtolower($request->getHost());
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($host !== '' && $host !== $appHost && ! in_array($host, ['localhost', '127.0.0.1'], true)) {
            $orgId = Cache::remember('org_domain:' . $host, 600, fn () => Organization::where('custom_domain', $host)->value('id') ?? 0);

            if ($orgId && ($organization = Organization::find($orgId))) {
                app()->instance('domain.organization', $organization);
                view()->share('domainOrganization', $organization);

                if (! $organization->custom_domain_verified_at || $organization->custom_domain_verified_at->lt(now()->subDay())) {
                    $organization->forceFill(['custom_domain_verified_at' => now()])->saveQuietly();
                }
            }
        }

        return $next($request);
    }

    public static function forget(?string $domain): void
    {
        if ($domain) {
            Cache::forget('org_domain:' . strtolower($domain));
        }
    }
}
