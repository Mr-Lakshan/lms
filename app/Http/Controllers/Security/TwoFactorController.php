<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Security\Totp;
use App\Security\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Security → Two-factor sign-in (every role). */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactor $twoFactor)
    {
    }

    public function show(Request $request)
    {
        $user = $request->user();
        $enabled = $this->twoFactor->enabled($user);

        // A new secret is kept in the session until the first code proves the app is set up.
        if (! $enabled && ! $request->session()->has('2fa.setup_secret')) {
            $request->session()->put('2fa.setup_secret', Totp::generateSecret());
        }
        $secret = $request->session()->get('2fa.setup_secret');
        $issuer = $user->organization?->name ?: config('app.name', 'LMS');

        return view('security.two-factor', [
            'user' => $user,
            'enabled' => $enabled,
            'required' => $this->twoFactor->requiredFor($user),
            'secret' => $enabled ? null : $secret,
            'qrUri' => $enabled ? null : Totp::uri($secret, $user->email, $issuer),
            'recoveryCodes' => session('2fa.recovery_codes'),
            'recoveryLeft' => $this->twoFactor->recoveryCodesLeft($user),
            'backUrl' => route('dashboard'),
        ]);
    }

    public function enable(Request $request)
    {
        $user = $request->user();
        $request->validate(['code' => ['required', 'string', 'max:10'], 'password' => ['required', 'string']]);
        $this->checkPassword($request);

        $secret = $request->session()->get('2fa.setup_secret');
        if (! $secret || Totp::verify($secret, $request->input('code')) === null) {
            throw ValidationException::withMessages(['code' => __('That code isn\'t right. Check the time on your phone is correct and try the newest code.')]);
        }

        $codes = $this->twoFactor->enable($user, $secret);
        $request->session()->forget('2fa.setup_secret');

        return redirect()->route('two-factor.show')->with('2fa.recovery_codes', $codes)
            ->with('success', __('Two-factor sign-in is on. Save your recovery codes now.'));
    }

    public function recoveryCodes(Request $request)
    {
        abort_unless($this->twoFactor->enabled($request->user()), 404);
        $request->validate(['password' => ['required', 'string']]);
        $this->checkPassword($request);

        return redirect()->route('two-factor.show')->with('2fa.recovery_codes', $this->twoFactor->regenerateRecoveryCodes($request->user()))
            ->with('success', __('New recovery codes made. The old ones no longer work.'));
    }

    public function disable(Request $request)
    {
        $user = $request->user();
        abort_unless($this->twoFactor->enabled($user), 404);
        if ($this->twoFactor->requiredFor($user)) {
            return back()->with('error', __('Your organization requires two-factor sign-in, so it can\'t be turned off.'));
        }
        $request->validate(['password' => ['required', 'string']]);
        $this->checkPassword($request);

        $this->twoFactor->disable($user);

        return redirect()->route('two-factor.show')->with('success', __('Two-factor sign-in is off.'))
            ->withoutCookie(TwoFactor::DEVICE_COOKIE);
    }

    private function checkPassword(Request $request): void
    {
        if (! Hash::check((string) $request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => __('The password is incorrect.')]);
        }
    }
}
