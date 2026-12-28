<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Phase 14.1: two-factor sign-in. The password was right; ask for the code before signing in
        // (unless this browser was trusted after an earlier two-factor sign-in).
        $user = Auth::user();
        $twoFactor = app(\App\Security\TwoFactor::class);
        if ($twoFactor->enabled($user) && ! $twoFactor->trustedDevice($user, $request)) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $request->session()->put('login.2fa', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'at' => now()->timestamp]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();
        \App\Support\ActivityLog::record('auth.login', $user, 'Signed in', user: $user);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if ($request->user()) {
            \App\Support\ActivityLog::record('auth.logout', $request->user(), 'Signed out');
        }
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
