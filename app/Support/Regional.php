<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Timezone, date/time format and language for whoever is looking at the page:
 * the user's own choice, else their organization's, else the platform default
 * (System Settings). Dates are stored in the app timezone and only converted for display.
 */
class Regional
{
    /** Date formats offered in settings: PHP format => example shown in the dropdown. */
    public const DATE_FORMATS = [
        'M j, Y' => 'Dec 15, 2026',
        'j M Y' => '15 Dec 2026',
        'd/m/Y' => '15/12/2026',
        'm/d/Y' => '12/15/2026',
        'd-m-Y' => '15-12-2026',
        'd.m.Y' => '15.12.2026',
        'Y-m-d' => '2026-12-15',
        'F j, Y' => 'December 15, 2026',
        'j F Y' => '15 December 2026',
    ];

    public const TIME_FORMATS = [
        'g:i A' => '2:30 PM (12-hour)',
        'H:i' => '14:30 (24-hour)',
    ];

    /** Languages the app knows how to name. Only those with a translation file (plus English) are offered. */
    public const LANGUAGE_NAMES = [
        'en' => 'English',
        'hi' => 'हिन्दी (Hindi)',
        'mr' => 'मराठी (Marathi)',
        'gu' => 'ગુજરાતી (Gujarati)',
        'bn' => 'বাংলা (Bengali)',
        'ta' => 'தமிழ் (Tamil)',
        'te' => 'తెలుగు (Telugu)',
        'ur' => 'اردو (Urdu)',
        'ar' => 'العربية (Arabic)',
        'es' => 'Español (Spanish)',
        'fr' => 'Français (French)',
        'de' => 'Deutsch (German)',
        'pt' => 'Português (Portuguese)',
    ];

    /** Formats used in the views and what they turn into. */
    private const DATE_ALIASES = ['M j, Y', 'M d, Y'];
    private const DATETIME_ALIASES = ['M j, Y g:i A', 'M d, Y h:i A'];

    /* ---------------- Options ---------------- */

    /** Every language that can be switched on: English + one entry per lang/{code}.json. */
    public static function installedLanguages(): array
    {
        $codes = ['en'];
        foreach (glob(lang_path('*.json')) ?: [] as $file) {
            $codes[] = basename($file, '.json');
        }

        return collect(array_unique($codes))
            ->mapWithKeys(fn ($c) => [$c => self::LANGUAGE_NAMES[$c] ?? strtoupper($c)])
            ->all();
    }

    /** Languages the super admin has switched on (always includes the default). */
    public static function enabledLanguages(): array
    {
        $installed = self::installedLanguages();
        $enabled = (array) config('lms.display.languages', ['en']);
        $enabled[] = config('lms.display.locale', 'en');
        $enabled[] = 'en';

        return array_intersect_key($installed, array_flip($enabled)) ?: ['en' => 'English'];
    }

    /** Timezones grouped by region for a <select>. */
    public static function timezoneGroups(): array
    {
        $groups = [];
        foreach (\DateTimeZone::listIdentifiers() as $tz) {
            $region = str_contains($tz, '/') ? strstr($tz, '/', true) : 'Other';
            $groups[$region][$tz] = str_replace(['/', '_'], [' / ', ' '], $tz);
        }

        return $groups;
    }

    /* ---------------- Current viewer ---------------- */

    private static function viewer(): ?User
    {
        return auth()->user();
    }

    private static function organization(): ?Organization
    {
        $user = self::viewer();

        return $user?->organization ?? (app()->bound('domain.organization') ? app('domain.organization') : null);
    }

    public static function timezone(): string
    {
        $tz = self::viewer()?->timezone ?: self::organization()?->timezone ?: config('lms.display.timezone') ?: config('app.timezone');

        return in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : config('app.timezone');
    }

    public static function dateFormat(): string
    {
        $f = self::organization()?->date_format ?: config('lms.display.date_format');

        return array_key_exists((string) $f, self::DATE_FORMATS) ? $f : 'M j, Y';
    }

    public static function timeFormat(): string
    {
        $f = self::organization()?->time_format ?: config('lms.display.time_format');

        return array_key_exists((string) $f, self::TIME_FORMATS) ? $f : 'g:i A';
    }

    public static function locale(): string
    {
        $enabled = self::enabledLanguages();
        foreach ([self::viewer()?->locale, self::organization()?->locale, config('lms.display.locale')] as $code) {
            if ($code && isset($enabled[$code])) {
                return $code;
            }
        }

        return 'en';
    }

    /* ---------------- Formatting ---------------- */

    /** A date/time in the viewer's timezone. Null stays null. */
    public static function local($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            $date = $value instanceof CarbonInterface ? Carbon::instance($value) : Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }

        return $date->copy()->setTimezone(self::timezone());
    }

    /** Date only, in the chosen format. */
    public static function date($value): ?string
    {
        return self::local($value)?->translatedFormat(self::dateFormat());
    }

    public static function time($value): ?string
    {
        return self::local($value)?->translatedFormat(self::timeFormat());
    }

    public static function datetime($value): ?string
    {
        return self::local($value)?->translatedFormat(self::dateFormat() . ' ' . self::timeFormat());
    }

    /**
     * Used by the views in place of ->format(): the usual date / date+time formats follow the
     * settings; any other display format keeps its shape but gets the viewer's timezone and language.
     */
    public static function format($value, string $format): ?string
    {
        if (in_array($format, self::DATE_ALIASES, true)) {
            return self::date($value);
        }
        if (in_array($format, self::DATETIME_ALIASES, true)) {
            return self::datetime($value);
        }
        if ($format === 'g:i A') {
            return self::time($value);
        }
        // Short forms such as "M j, g:i A": switch the clock style to match the setting.
        if (self::timeFormat() === 'H:i') {
            $format = str_replace(['g:i A', 'h:i A'], 'H:i', $format);
        }

        return self::local($value)?->translatedFormat($format);
    }

    /** Value for an <input type="datetime-local"> in the viewer's timezone. */
    public static function input($value): string
    {
        return self::local($value)?->format('Y-m-d\TH:i') ?? '';
    }

    /** Read a datetime-local value typed in the viewer's timezone, as app-timezone Carbon. */
    public static function parseInput(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, self::timezone())->setTimezone(config('app.timezone'));
    }

    /**
     * Convert datetime-local fields of a request from the viewer's timezone to the app timezone
     * before validation, so rules like "after:now" and the saved value are both right.
     */
    public static function convertRequestInputs(\Illuminate\Http\Request $request, array $fields): void
    {
        $converted = [];
        foreach ($fields as $field) {
            $value = $request->input($field);
            if (is_string($value) && trim($value) !== '') {
                try {
                    $converted[$field] = self::parseInput($value)->format('Y-m-d H:i:s');
                } catch (\Throwable) {
                    // leave it: the "date" rule will report it
                }
            }
        }
        $request->merge($converted);
    }

    /** Example of the chosen formats, for settings pages. */
    public static function example(?string $date = null, ?string $time = null): string
    {
        $now = now();

        return $now->translatedFormat(($date ?: self::dateFormat()) . ' ' . ($time ?: self::timeFormat()));
    }
}
