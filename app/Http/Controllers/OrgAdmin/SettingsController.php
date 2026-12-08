<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Services\MediaService;
use App\Services\OrganizationMailer;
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
        $organization = auth()->user()->organization;

        $validated = $request->validate([
            // Profile
            'name' => 'required|string|max:255',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',

            // Logo
            'logo' => 'nullable|image|mimes:jpeg,jpg,png,svg,webp|max:' . config('lms.uploads.max_kb.logo'),
            'remove_logo' => 'nullable|boolean',

            // Branding
            'primary_color' => ['nullable', 'regex:/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/'],
            'secondary_color' => ['nullable', 'regex:/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/'],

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
        ]);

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

        $organization->fill($validated);
        $organization->save();

        return redirect()->route('admin.settings.index')
            ->with('success', 'Organization settings updated successfully!');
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
