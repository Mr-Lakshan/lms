<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\PlatformSettings;
use App\Support\Regional;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * System Settings (super admin): platform defaults for every organization.
 * Each section is saved on its own. An empty field means "use the default from .env".
 */
class SettingsController extends Controller
{
    /** Upload limit fields: setting key => [label, help]. Entered in MB, stored in KB. */
    public const UPLOADS = [
        'upload_video_kb' => ['Lesson videos', 'Largest video a teacher can upload to a lesson.'],
        'upload_pdf_kb' => ['Lesson PDFs', 'PDF lessons and documents.'],
        'upload_image_kb' => ['Lesson & question images', 'Images inside lessons and quiz questions.'],
        'upload_thumbnail_kb' => ['Course thumbnails', 'The picture shown on a course card.'],
        'assignment_max_file_kb' => ['Assignment files', 'Highest per-file limit a teacher can set on an assignment.'],
        'upload_logo_kb' => ['Organization logos', 'Logo upload in organization settings.'],
        'upload_avatar_kb' => ['Profile photos', 'User profile pictures.'],
        'upload_import_kb' => ['Import files', 'CSV / Excel files for importing questions or users.'],
    ];

    public function index(PlatformSettings $settings)
    {
        $saved = $settings->all();
        $defaults = collect(PlatformSettings::MAP)->keys()->mapWithKeys(fn ($k) => [$k => $settings->defaultFor($k)])->all();

        return view('superadmin.settings.index', [
            'saved' => $saved,
            'defaults' => $defaults,
            'uploads' => self::UPLOADS,
            'php' => $this->phpLimits(),
            'installedLanguages' => Regional::installedLanguages(),
            'timezones' => Regional::timezoneGroups(),
            'hasMailPassword' => ! empty($saved['mail_password']),
            'hasAiKey' => ! empty($saved['ai_api_key']),
            'performance' => \App\Support\PerformanceStatus::checks(),
            'aiUsage' => app(\App\Ai\AiService::class)->usageThisMonth(),
            'aiOrgsWithOwnKey' => \App\Models\Organization::whereNotNull('ai_settings')->get(['id', 'ai_settings'])
                ->filter(fn ($o) => ! empty($o->ai_settings['own_key']) && ! empty($o->ai_settings['api_key']))->count(),
        ]);
    }

    public function update(Request $request, string $section, PlatformSettings $settings)
    {
        $values = match ($section) {
            'general' => $request->validate([
                'platform_name' => ['nullable', 'string', 'max:100'],
                'support_email' => ['nullable', 'email', 'max:255'],
            ]),

            'performance' => $request->validate([
                'cdn_url' => ['nullable', 'url:https', 'max:255', 'regex:/^https:\/\/[^\/?#]+(\/[^?#]*)?$/'],
            ], ['cdn_url.url' => 'The CDN address must start with https://.', 'cdn_url.regex' => 'Enter only the CDN address, like https://cdn.example.com.']),

            'security' => $request->validate([
                'privacy_policy_url' => ['nullable', 'url:https,http', 'max:500'],
                'activity_log_days' => ['nullable', 'integer', 'min:30', 'max:3650'],
            ]) + ['force_https' => $request->boolean('force_https') ? 1 : 0],

            'email' => $this->emailValues($request, $settings),

            'uploads' => $this->uploadValues($request),

            'regional' => $request->validate([
                'timezone' => ['nullable', Rule::in(\DateTimeZone::listIdentifiers())],
                'date_format' => ['nullable', Rule::in(array_keys(Regional::DATE_FORMATS))],
                'time_format' => ['nullable', Rule::in(array_keys(Regional::TIME_FORMATS))],
            ]),

            'language' => $this->languageValues($request),

            'ai' => $this->aiValues($request, $settings),

            default => abort(404),
        };

        $before = collect(array_keys($values))->mapWithKeys(fn ($k) => [$k => $settings->get($k)])->all();
        $settings->save($values);

        $labels = ['general' => 'General', 'email' => 'Email', 'uploads' => 'Upload limit', 'regional' => 'Date & time', 'language' => 'Language', 'ai' => 'AI', 'security' => 'Security & privacy', 'performance' => 'Performance'];
        $changed = \App\Support\ActivityLog::changedKeys($before, $values);
        if ($changed || $request->boolean('clear_ai_api_key')) {
            \App\Support\ActivityLog::record('settings.updated', null, "Changed system settings ({$labels[$section]}): " . implode(', ', $changed ?: ['ai_api_key']), ['section' => $section, 'changed' => $changed]);
        }

        return redirect()->to(route('superadmin.settings.index') . '#' . $section)
            ->with('success', $labels[$section] . ' settings saved.');
    }

    /** Send a test email through the platform's default mail settings. */
    public function testEmail(Request $request, PlatformSettings $settings)
    {
        $request->validate(['test_email' => ['required', 'email']]);

        try {
            Mail::raw(
                'This is a test email from ' . config('app.name') . ".\n\n"
                . ($settings->hasMailServer()
                    ? 'It was sent through the platform SMTP server (' . config('mail.mailers.smtp.host') . ').'
                    : 'No platform SMTP server is set in System Settings, so the mail settings from .env were used (' . config('mail.default') . ').')
                . "\n\nIf you received this, email delivery is working.",
                fn ($m) => $m->to($request->input('test_email'))->subject('Test email from ' . config('app.name'))
            );
        } catch (\Throwable $e) {
            return redirect()->to(route('superadmin.settings.index') . '#email')
                ->withErrors(['test_email' => 'Test email failed: ' . $e->getMessage()])->withInput();
        }

        return redirect()->to(route('superadmin.settings.index') . '#email')
            ->with('success', 'Test email sent to ' . $request->input('test_email') . '.');
    }

    /** System Settings → Performance → "Clear cache". */
    public function clearCache()
    {
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Artisan::call('view:clear');
        \App\Support\ActivityLog::record('settings.updated', null, 'Cleared the application cache');

        return redirect()->to(route('superadmin.settings.index') . '#performance')->with('success', 'Cache cleared. Pages may be a little slower until it fills again.');
    }

    /** Check the saved platform AI key with one tiny request. */
    public function testAi(PlatformSettings $settings, \App\Ai\AiService $ai)
    {
        $back = redirect()->to(route('superadmin.settings.index') . '#ai');
        if (! $settings->get('ai_api_key')) {
            return $back->with('error', 'Save an AI API key first.');
        }

        $provider = $settings->get('ai_provider', 'openai');
        try {
            $ai->test($provider, (string) $settings->get('ai_model'), $settings->get('ai_api_key'), null, auth()->id());
        } catch (\App\Ai\AiException $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with('success', 'Connected to ' . \App\Ai\AiClient::label($provider) . ' (' . ($settings->get('ai_model') ?: \App\Ai\AiClient::defaultModel($provider)) . ').');
    }

    private function aiValues(Request $request, PlatformSettings $settings): array
    {
        $data = $request->validate([
            'ai_provider' => ['required', Rule::in(array_keys(\App\Ai\AiClient::PROVIDERS))],
            'ai_model' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\/-]+$/'],
            'ai_api_key' => ['nullable', 'string', 'max:500'],
            'ai_monthly_limit' => ['nullable', 'integer', 'min:0', 'max:10000000'],
        ], ['ai_model.regex' => 'The model name can only contain letters, numbers, dots, dashes, colons and slashes.']);

        // Blank key keeps the saved one, unless "remove" is ticked. A new provider needs a new key.
        if (($data['ai_api_key'] ?? '') === '') {
            unset($data['ai_api_key']);
            if ($request->boolean('clear_ai_api_key') || $data['ai_provider'] !== $settings->get('ai_provider', 'openai')) {
                $settings->forget('ai_api_key');
            }
        }
        if (empty($data['ai_monthly_limit'])) {
            $data['ai_monthly_limit'] = null;
        }

        return $data;
    }

    private function emailValues(Request $request, PlatformSettings $settings): array
    {
        $data = $request->validate([
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_encryption' => ['nullable', 'in:tls,ssl,none'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
        ]);

        // Blank password keeps the saved one, unless "remove" is ticked or the server is cleared.
        if (($data['mail_password'] ?? '') === '') {
            unset($data['mail_password']);
            if ($request->boolean('clear_mail_password') || empty($data['mail_host'])) {
                $settings->forget('mail_password');
            }
        }
        if (($data['mail_encryption'] ?? null) === 'none') {
            $data['mail_encryption'] = 'none';
        }

        return $data;
    }

    private function uploadValues(Request $request): array
    {
        $rules = ['storage_quota_mb' => ['nullable', 'integer', 'min:0', 'max:10485760']];
        foreach (array_keys(self::UPLOADS) as $key) {
            $rules[$key] = ['nullable', 'numeric', 'min:0.1', 'max:51200'];
        }
        $data = $request->validate($rules, [], collect(self::UPLOADS)->map(fn ($v) => $v[0])->all());

        foreach (array_keys(self::UPLOADS) as $key) {
            $data[$key] = isset($data[$key]) && $data[$key] !== '' ? (int) round($data[$key] * 1024) : null;
        }

        return $data;
    }

    private function languageValues(Request $request): array
    {
        $installed = array_keys(Regional::installedLanguages());
        $data = $request->validate([
            'locale' => ['required', Rule::in($installed)],
            'languages' => ['nullable', 'array'],
            'languages.*' => [Rule::in($installed)],
        ]);

        $languages = array_values(array_unique(array_merge(['en'], $data['languages'] ?? [], [$data['locale']])));

        return [
            'locale' => $data['locale'] === 'en' ? null : $data['locale'],
            'languages' => $languages === ['en'] ? null : $languages,
        ];
    }

    /** PHP's own limits: uploads above these fail before Laravel sees them. */
    private function phpLimits(): array
    {
        $toKb = function (string $v): int {
            $v = trim($v);
            $n = (float) $v;
            return (int) match (strtolower(substr($v, -1))) {
                'g' => $n * 1024 * 1024,
                'm' => $n * 1024,
                'k' => $n,
                default => $n / 1024,
            };
        };
        $upload = $toKb((string) ini_get('upload_max_filesize'));
        $post = $toKb((string) ini_get('post_max_size'));

        return [
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'max_execution_time' => ini_get('max_execution_time'),
            'effective_kb' => $post > 0 ? min($upload, $post) : $upload,
        ];
    }
}
