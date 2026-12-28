<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\TwoFactor;
use App\Support\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Second sign-in step: the password was right, now the code. */
class TwoFactorChallengeController extends Controller
{
    private const PENDING_MINUTES = 10;

    public function __construct(private TwoFactor $twoFactor)
    {
    }

    public function show(Request $request)
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => __('Please sign in again.')]);
        }

        return view('auth.two-factor-challenge', [
            'maskedEmail' => $this->mask($user->email),
            'recoveryLeft' => $this->twoFactor->recoveryCodesLeft($user),
        ]);
    }

    public function store(Request $request)
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['email' => __('Please sign in again.')]);
        }

        $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:30'],
        ]);

        $key = '2fa-challenge:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => __('Too many tries. Please wait :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $code = trim((string) $request->input('code'));
        $recovery = trim((string) $request->input('recovery_code'));
        $ok = match (true) {
            $recovery !== '' => $this->twoFactor->useRecoveryCode($user, $recovery),
            $code !== '' => $this->twoFactor->verifyAppCode($user, $code) || $this->twoFactor->verifyEmailCode($user, $code),
            default => false,
        };

        if (! $ok) {
            RateLimiter::hit($key, 300);
            ActivityLog::record('security.2fa_failed', $user, 'Wrong two-factor code at sign-in', user: $user);
            throw ValidationException::withMessages([$recovery !== '' ? 'recovery_code' : 'code' => __('That code isn\'t right. Please try again.')]);
        }

        RateLimiter::clear($key);
        $pending = $request->session()->pull('login.2fa');
        Auth::loginUsingId($user->id, (bool) ($pending['remember'] ?? false));
        $request->session()->regenerate();

        ActivityLog::record('auth.login', $user, 'Signed in (with two-factor)', ['two_factor' => true], user: $user);

        $response = redirect()->intended(route('dashboard', absolute: false));
        if ($request->boolean('trust_device')) {
            $response->withCookie($this->twoFactor->deviceCookie($user));
        }

        return $response;
    }

    /** "Email me a code instead". */
    public function email(Request $request)
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $key = '2fa-email-send:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return back()->with('status', __('A code was just sent. You can ask for another in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]));
        }
        RateLimiter::hit($key, 60);

        try {
            $this->twoFactor->sendEmailCode($user);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['code' => __('The email could not be sent. Use your authenticator app or a recovery code.')]);
        }

        return back()->with('status', __('We emailed a 6-digit code to :email. It expires in 10 minutes.', ['email' => $this->mask($user->email)]));
    }

    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('login.2fa');
        if (! $pending || (now()->timestamp - (int) $pending['at']) > self::PENDING_MINUTES * 60) {
            $request->session()->forget('login.2fa');

            return null;
        }
        $user = User::find($pending['id']);

        return $user && $user->is_active && $this->twoFactor->enabled($user) ? $user : null;
    }

    private function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1) . str_repeat('•', min(6, max(2, mb_strlen($name) - 1))) . '@' . $domain;
    }
}
