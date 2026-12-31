<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Services\MediaService;
use App\Services\OrganizationMailer;
use App\Http\Middleware\ResolveOrganizationDomain;
use App\Support\Regional;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index()
    {
        $organization = auth()->user()->organization;
        return view('orgadmin.settings.index', compact('organization'));
    }

    public function update(Request $request, MediaService $media)
    {
        // Read fresh: the custom-domain check may have just updated this row in the same request.
        $organization = auth()->user()->organization()->firstOrFail();

        // "https://Learn.School.com/login" → "learn.school.com"
        if ($request->filled('custom_domain')) {
            $request->merge(['custom_domain' => self::normalizeDomain($request->input('custom_domain'))]);
        }

        $validated = $request->validate([
            // Profile
            'name' => 'required|string|max:255',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'privacy_policy_url' => ['nullable', 'url:https,http', 'max:500'],

            // Logo
            'logo' => 'nullable|image|mimes:jpeg,jpg,png,svg,webp|max:' . config('lms.uploads.max_kb.logo'),
            'remove_logo' => 'nullable|boolean',

            // Branding
            'primary_color' => ['nullable', 'regex:/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/'],
            'secondary_color' => ['nullable', 'regex:/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/'],
            'font_family' => ['nullable', Rule::in(array_keys(config('lms.fonts')))],

            // Language & region (empty = platform default)
            'timezone' => ['nullable', Rule::in(\DateTimeZone::listIdentifiers())],
            'date_format' => ['nullable', Rule::in(array_keys(Regional::DATE_FORMATS))],
            'time_format' => ['nullable', Rule::in(array_keys(Regional::TIME_FORMATS))],
            'locale' => ['nullable', Rule::in(array_keys(Regional::enabledLanguages()))],

            // Custom domain
            'custom_domain' => [
                'nullable', 'string', 'max:253',
                'regex:/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/',
                Rule::unique('organizations', 'custom_domain')->ignore($organization->id),
                function ($attribute, $value, $fail) {
                    $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
                    if ($value === $appHost || filter_var($value, FILTER_VALIDATE_IP)) {
                        $fail('Use your own domain or subdomain, not the platform address or an IP address.');
                    }
                },
            ],

            // Certificates
            'certificate_signatory_name' => 'nullable|string|max:255',
            'certificate_signatory_title' => 'nullable|string|max:255',

            // Email / SMTP
            'mail_host' => 'nullable|string|max:255',
            'mail_port' => 'nullable|integer|min:1|max:65535',
            'mail_username' => 'nullable|string|max:255',
            'mail_password' => 'nullable|string|max:255',
            'mail_encryption' => 'nullable|in:tls,ssl,none',
            'mail_from_address' => 'nullable|email|max:255',
            'mail_from_name' => 'nullable|string|max:255',
        ], [
            'primary_color.regex' => 'Primary color must be a valid hex code, e.g. #7E513B.',
            'secondary_color.regex' => 'Secondary color must be a valid hex code, e.g. #B08470.',
            'custom_domain.regex' => 'Enter a domain like learn.yourschool.com (no https:// or slashes).',
            'custom_domain.unique' => 'Another organization already uses this domain.',
        ]);

        // A new domain has to be reached again before it counts as working.
        $oldDomain = $organization->custom_domain;
        if (($validated['custom_domain'] ?? null) !== $oldDomain) {
            $organization->custom_domain_verified_at = null;
            ResolveOrganizationDomain::forget($oldDomain);
            ResolveOrganizationDomain::forget($validated['custom_domain'] ?? null);
        }
        if (($validated['font_family'] ?? null) === 'figtree') {
            $validated['font_family'] = null;
        }

        // Handle logo removal
        if ($request->boolean('remove_logo') && $organization->logo) {
            $media->delete($organization->logo);
            $organization->logo = null;
        }

        // Handle logo upload
        if ($request->hasFile('logo')) {
            if ($organization->logo) {
                $media->delete($organization->logo);
            }
            $organization->logo = $media->store($request->file('logo'), 'organizations/logos', 'logo', $organization, $organization->id);
        }

        // Keep an existing SMTP password if the field is left blank
        if (empty($validated['mail_password'])) {
            unset($validated['mail_password']);
        }
        if (($validated['mail_encryption'] ?? null) === 'none') {
            $validated['mail_encryption'] = null;
        }

        // logo is applied above; remove non-column keys before mass update
        unset($validated['logo'], $validated['remove_logo']);

        $organization->forceFill(collect($validated)->only([
            'font_family', 'timezone', 'date_format', 'time_format', 'locale', 'custom_domain',
        ])->all());
        $organization->fill(collect($validated)->except([
            'font_family', 'timezone', 'date_format', 'time_format', 'locale', 'custom_domain',
        ])->all());
        $organization->save();

        return redirect()->route('admin.settings.index')
            ->with('success', 'Organization settings updated successfully!');
    }

    /** Strip scheme, path, port and a trailing dot; lower-case. */
    public static function normalizeDomain(?string $value): ?string
    {
        $value = strtolower(trim((string) $value));
        $value = preg_replace('~^[a-z]+://~', '', $value);
        $value = preg_replace('~[/?#].*$~', '', $value);
        $value = preg_replace('~:\d+$~', '', $value);

        return rtrim($value, '.') ?: null;
    }

    /**
     * Send a test email through the organization's SMTP settings.
     */
    public function testEmail(Request $request, OrganizationMailer $mailer)
    {
        $request->validate([
            'test_email' => 'required|email',
        ]);

        $organization = auth()->user()->organization;
        $from = $mailer->from($organization);

        try {
            $mailer->for($organization)->raw(
                "This is a test email from {$organization->name}.\n\n"
                . ($organization->hasCustomMailer()
                    ? "It was sent through your SMTP server ({$organization->mail_host})."
                    : "Your organization has no SMTP server set, so the platform's default mail settings were used.")
                . "\n\nIf you received this, email delivery is working.",
                function ($message) use ($request, $from, $organization) {
                    $message->to($request->input('test_email'))
                        ->from($from['address'], $from['name'])
                        ->subject("Test email from {$organization->name}");
                }
            );
        } catch (\Throwable $e) {
            return redirect()->route('admin.settings.index')
                ->withErrors(['test_email' => 'Test email failed: ' . $e->getMessage()])
                ->withInput();
        }

        return redirect()->route('admin.settings.index')
            ->with('success', 'Test email sent to ' . $request->input('test_email') . '.');
    }
}
