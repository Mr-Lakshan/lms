<?php

namespace App\Security;

use App\Mail\TwoFactorCodeMail;
use App\Models\User;
use App\Services\OrganizationMailer;
use App\Support\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie as HttpCookie;

/**
 * Two-factor sign-in: an authenticator app (TOTP) with email codes and one-time recovery
 * codes as backups, plus "remember this device for 30 days".
 */
class TwoFactor
{
    public const POLICIES = [
        'off' => 'Optional for everyone',
        'admins' => 'Required for admins',
        'staff' => 'Required for admins and teachers',
        'all' => 'Required for everyone (including students)',
    ];

    public const RECOVERY_CODES = 8;
    public const DEVICE_COOKIE = 'lms_trusted_device';
    public const DEVICE_DAYS = 30;
    private const EMAIL_CODE_MINUTES = 10;

    public function enabled(?User $user): bool
    {
        return $user !== null && $user->two_factor_confirmed_at !== null && ! empty($user->two_factor_secret);
    }

    /** The organization's policy makes 2FA compulsory for this user. */
    public function requiredFor(User $user): bool
    {
        $policy = $user->organization?->two_factor_policy ?? 'off';

        return match ($policy) {
            'admins' => $user->role === 'org_admin',
            'staff' => in_array($user->role, ['org_admin', 'teacher'], true),
            'all' => in_array($user->role, ['org_admin', 'teacher', 'student'], true),
            default => false,
        };
    }

    /* ---------- Setup ---------- */

    /** Save the confirmed secret; returns the new recovery codes (shown once). */
    public function enable(User $user, string $secret): array
    {
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();
        $codes = $this->regenerateRecoveryCodes($user);
        ActivityLog::record('security.2fa_enabled', $user, 'Turned on two-factor sign-in', user: $user);

        return $codes;
    }

    public function disable(User $user, ?User $by = null): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

        $by && $by->id !== $user->id
            ? ActivityLog::record('security.2fa_reset', $user, "Reset two-factor sign-in for {$user->name}", user: $by)
            : ActivityLog::record('security.2fa_disabled', $user, 'Turned off two-factor sign-in', user: $user);
    }

    /** @return array<int, string> plain codes like "a1b2c-3d4e5" */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, self::RECOVERY_CODES))->map(fn () => Str::lower(Str::random(5) . '-' . Str::random(5)))->all();
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($c) => hash('sha256', $c), $codes)])->save();

        return $codes;
    }

    public function recoveryCodesLeft(User $user): int
    {
        return count((array) $user->two_factor_recovery_codes);
    }

    /* ---------- Checking codes ---------- */

    /** Authenticator app code; each code works only once. */
    public function verifyAppCode(User $user, string $code): bool
    {
        if (! $this->enabled($user)) {
            return false;
        }
        $step = Totp::verify($user->two_factor_secret, $code);
        if ($step === null) {
            return false;
        }

        // Block replaying the same code (it stays valid for up to 90 seconds).
        return Cache::add("2fa-used:{$user->id}:{$step}", true, now()->addMinutes(3));
    }

    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = hash('sha256', Str::lower(trim($code)));
        $codes = (array) $user->two_factor_recovery_codes;
        $index = array_search($hash, $codes, true);
        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();
        ActivityLog::record('security.recovery_code_used', $user, 'Signed in with a recovery code (' . count($codes) . ' left)', user: $user);

        return true;
    }

    public function sendEmailCode(User $user): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put("2fa-email:{$user->id}", ['hash' => hash('sha256', $code), 'tries' => 0], now()->addMinutes(self::EMAIL_CODE_MINUTES));

        $mail = new TwoFactorCodeMail($user, $code, self::EMAIL_CODE_MINUTES);
        $user->organization
            ? app(OrganizationMailer::class)->for($user->organization)->to($user->email, $user->name)->send($mail)
            : Mail::to($user->email, $user->name)->send($mail);
    }

    public function verifyEmailCode(User $user, string $code): bool
    {
        $key = "2fa-email:{$user->id}";
        $saved = Cache::get($key);
        if (! $saved) {
            return false;
        }
        if (hash_equals($saved['hash'], hash('sha256', preg_replace('/\s+/', '', $code)))) {
            Cache::forget($key);

            return true;
        }
        // Five wrong tries and the code is gone.
        $saved['tries']++;
        $saved['tries'] >= 5 ? Cache::forget($key) : Cache::put($key, $saved, now()->addMinutes(self::EMAIL_CODE_MINUTES));

        return false;
    }

    /* ---------- Trusted devices ---------- */

    private function deviceHash(User $user): string
    {
        return hash_hmac('sha256', $user->id . '|' . $user->two_factor_secret . '|' . $user->two_factor_confirmed_at?->timestamp, (string) config('app.key'));
    }

    public function deviceCookie(User $user): HttpCookie
    {
        return Cookie::make(self::DEVICE_COOKIE, encrypt(['u' => $user->id, 'h' => $this->deviceHash($user)]), self::DEVICE_DAYS * 24 * 60);
    }

    /** This browser was trusted after a 2FA sign-in (turning 2FA off and on again forgets it). */
    public function trustedDevice(User $user, Request $request): bool
    {
        $value = $request->cookie(self::DEVICE_COOKIE);
        if (! $value) {
            return false;
        }
        try {
            $data = decrypt($value);
        } catch (\Throwable) {
            return false;
        }

        return is_array($data) && (int) ($data['u'] ?? 0) === $user->id && hash_equals($this->deviceHash($user), (string) ($data['h'] ?? ''));
    }
}
