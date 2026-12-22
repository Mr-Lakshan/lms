<?php

namespace App\Http\Middleware;

use App\Support\Regional;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon as IlluminateCarbon;

/** Sets the language for this request: the user's choice, else their organization's, else the platform default. */
class ApplyRegionalSettings
{
    public function handle(Request $request, Closure $next)
    {
        // Prices everywhere use the organization's currency (Settings → Payments).
        $org = $request->user()?->organization ?? (app()->bound('domain.organization') ? app('domain.organization') : null);
        if ($org) {
            config(['lms.currency_symbol' => $org->currencySymbol()]);
        }

        $locale = Regional::locale();
        app()->setLocale($locale);
        Carbon::setLocale($locale);
        IlluminateCarbon::setLocale($locale);

        return $next($request);
    }
}
