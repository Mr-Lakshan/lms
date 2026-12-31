<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-wide settings managed by the super admin (System Settings).
 *
 * Saved values live in the `settings` table and are applied on top of config/*.php at boot,
 * so the rest of the app keeps reading config() as before. An empty value means
 * "use the default from .env / config", which is also what the form shows as the placeholder.
 */
class PlatformSettings
{
    private const CACHE_KEY = 'lms.platform_settings';

    /** key => config path it overrides (null = stored only). */
    public const MAP = [
        // General
        'platform_name' => 'app.name',
        'support_email' => 'lms.support_email',

        // Email (platform default; organizations can use their own SMTP)
        'mail_host' => 'mail.mailers.smtp.host',
        'mail_port' => 'mail.mailers.smtp.port',
        'mail_username' => 'mail.mailers.smtp.username',
        'mail_password' => 'mail.mailers.smtp.password',
        'mail_encryption' => null,
        'mail_from_address' => 'mail.from.address',
        'mail_from_name' => 'mail.from.name',

        // Upload limits (KB)
        'upload_thumbnail_kb' => 'lms.uploads.max_kb.thumbnail',
        'upload_image_kb' => 'lms.uploads.max_kb.image',
        'upload_pdf_kb' => 'lms.uploads.max_kb.pdf',
        'upload_video_kb' => 'lms.uploads.max_kb.video',
        'upload_logo_kb' => 'lms.uploads.max_kb.logo',
        'upload_avatar_kb' => 'lms.uploads.max_kb.avatar',
        'upload_import_kb' => 'lms.uploads.max_kb.import',
        'assignment_max_file_kb' => 'lms.assignments.max_file_kb',
        'storage_quota_mb' => 'lms.storage_quota_mb',

        // Date, time and language defaults
        'timezone' => 'lms.display.timezone',
        'date_format' => 'lms.display.date_format',
        'time_format' => 'lms.display.time_format',
        'locale' => 'lms.display.locale',
        'languages' => 'lms.display.languages',

        // AI (Phase 13.5): platform key used by every organization without its own key
        'ai_provider' => null,
        'ai_model' => null,
        'ai_api_key' => null,
        'ai_monthly_limit' => null,   // AI requests per organization per month on the platform key (empty = no limit)

        // Activity log (Phase 14.1): entries older than this are deleted daily
        'activity_log_days' => null,

        // Privacy & security (Phase 14.1 part 2)
        'privacy_policy_url' => null,   // platform default; organizations can set their own
        'force_https' => null,          // 1 = redirect to https, HSTS, secure cookies
        'backup_enabled' => null,       // nightly backup (default on)
        'backup_keep' => null,          // how many backups to keep (default 7)
        'backup_files' => null,         // include uploaded files (default on)
        'backup_password' => null,      // optional zip password (AES-256)

        // Performance (Phase 14.2): pull-zone CDN in front of /storage and /build (e.g. https://cdn.example.com)
        'cdn_url' => null,
    ];

    public const ENCRYPTED = ['mail_password', 'ai_api_key', 'backup_password'];
    public const INTEGERS = [
        'mail_port', 'upload_thumbnail_kb', 'upload_image_kb', 'upload_pdf_kb', 'upload_video_kb',
        'upload_logo_kb', 'upload_avatar_kb', 'upload_import_kb', 'assignment_max_file_kb', 'storage_quota_mb',
        'ai_monthly_limit', 'activity_log_days', 'force_https', 'backup_enabled', 'backup_keep', 'backup_files',
    ];
    public const ARRAYS = ['languages'];

    /** Config values as they were before any saved setting was applied (the .env defaults). */
    private static ?array $defaults = null;

    /** Saved values (decoded). */
    public function all(): array
    {
        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::pluck('value', 'key')->all());
        } catch (\Throwable) {
            return []; // not installed yet / no settings table
        }

        $out = [];
        foreach ($rows as $key => $value) {
            if (! array_key_exists($key, self::MAP) || $value === null || $value === '') {
                continue;
            }
            if (in_array($key, self::ENCRYPTED, true)) {
                try {
                    $value = Crypt::decryptString($value);
                } catch (\Throwable) {
                    continue; // APP_KEY changed: treat as not set
                }
            }
            if (in_array($key, self::ARRAYS, true)) {
                $value = json_decode($value, true) ?: [];
            } elseif (in_array($key, self::INTEGERS, true)) {
                $value = (int) $value;
            }
            $out[$key] = $value;
        }

        return $out;
    }

    public function get(string $key, $default = null)
    {
        return $this->all()[$key] ?? $default;
    }

    /** The value used when nothing is saved (from .env / config files). */
    public function defaultFor(string $key)
    {
        $this->rememberDefaults();
        $path = self::MAP[$key] ?? null;

        return $path ? data_get(self::$defaults, $path) : null;
    }

    /**
     * Save values. Null / '' removes the saved value (back to the default).
     * Passwords: a missing key keeps the saved one; use forget() to clear it.
     */
    public function save(array $values): void
    {
        foreach ($values as $key => $value) {
            if (! array_key_exists($key, self::MAP)) {
                continue;
            }
            if ($value === null || $value === '' || $value === []) {
                Setting::where('key', $key)->delete();
                continue;
            }
            if (in_array($key, self::ARRAYS, true)) {
                $value = json_encode(array_values((array) $value));
            } elseif (in_array($key, self::ENCRYPTED, true)) {
                $value = Crypt::encryptString((string) $value);
            }
            Setting::updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }

        $this->flush();
        $this->apply();
    }

    public function forget(string ...$keys): void
    {
        Setting::whereIn('key', $keys)->delete();
        $this->flush();
        $this->apply();
    }

    public function flush(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
        }
    }

    /** Has the super admin filled in a platform SMTP server? */
    public function hasMailServer(): bool
    {
        return (bool) $this->get('mail_host');
    }

    /** Push saved settings into config(). Called at boot and after saving. */
    public function apply(): void
    {
        $this->rememberDefaults();

        // Start from the defaults so a removed setting really goes back to them.
        foreach (self::MAP as $key => $path) {
            if ($path) {
                config([$path => data_get(self::$defaults, $path)]);
            }
        }
        config(['mail.default' => self::$defaults['mail']['default']]);

        $saved = $this->all();
        foreach ($saved as $key => $value) {
            if ($path = self::MAP[$key]) {
                config([$path => $value]);
            }
        }

        // Platform SMTP server → make it the default mailer.
        if (! empty($saved['mail_host'])) {
            $ssl = ($saved['mail_encryption'] ?? null) === 'ssl';
            config([
                'mail.mailers.smtp.scheme' => $ssl ? 'smtps' : 'smtp',
                'mail.mailers.smtp.port' => (int) ($saved['mail_port'] ?? ($ssl ? 465 : 587)),
                'mail.mailers.smtp.timeout' => 15,
            ]);
            // Tests always keep the array mailer.
            if (! app()->runningUnitTests()) {
                config(['mail.default' => 'smtp']);
            }
        }
        if (empty($saved['mail_from_name']) && ! empty($saved['platform_name'])) {
            config(['mail.from.name' => $saved['platform_name']]);
        }
        try {
            Mail::purge('smtp');
        } catch (\Throwable) {
        }

        // CDN (Phase 14.2): uploaded media (/storage) and CSS/JS (/build) from a pull-zone CDN.
        $cdn = rtrim((string) ($saved['cdn_url'] ?? ''), '/');
        config(['filesystems.disks.public.url' => $cdn !== '' ? $cdn . '/storage' : self::$defaults['public_url']]);
        try {
            \Illuminate\Support\Facades\Storage::forgetDisk('public');
            \Illuminate\Support\Facades\URL::useAssetOrigin($cdn !== '' ? $cdn : self::$defaults['asset_url']);
        } catch (\Throwable) {
        }

        // Livewire's temporary upload must allow the biggest file any form accepts.
        $largest = max(array_map('intval', (array) config('lms.uploads.max_kb')) + [0 => 0]);
        config(['livewire.temporary_file_upload.rules' => ['required', 'file', 'max:' . max($largest, 12288)]]);
    }

    private function rememberDefaults(): void
    {
        if (self::$defaults === null) {
            self::$defaults = [
                'app' => ['name' => config('app.name')],
                'mail' => ['default' => config('mail.default'), 'from' => config('mail.from'), 'mailers' => ['smtp' => config('mail.mailers.smtp')]],
                'lms' => config('lms'),
                'public_url' => config('filesystems.disks.public.url'),
                'asset_url' => config('app.asset_url'),
            ];
        }
    }

    /** For tests: forget the captured defaults. */
    public static function resetDefaults(): void
    {
        self::$defaults = null;
    }
}
