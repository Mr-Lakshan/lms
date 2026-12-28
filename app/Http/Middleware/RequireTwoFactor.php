<?php

namespace App\Http\Middleware;

use App\Security\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** When the organization requires two-factor sign-in, users without it are sent to set it up first. */
class RequireTwoFactor
{
    private const ALLOWED = ['two-factor.*', 'logout', 'password.*', 'verification.*', 'login', 'install.*'];

    public function __construct(private TwoFactor $twoFactor)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $request->routeIs(...self::ALLOWED) || $this->twoFactor->enabled($user) || ! $this->twoFactor->requiredFor($user)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('Set up two-factor sign-in first.')], 403);
        }

        return redirect()->route('two-factor.show')
            ->with('error', __('Your organization requires two-factor sign-in. Please set it up to continue.'));
    }
}
