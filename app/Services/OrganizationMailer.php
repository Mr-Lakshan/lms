<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Mail;

/**
 * Builds a mailer that uses the organization's own SMTP settings
 * (Settings → Email). Falls back to the app's default mailer.
 */
class OrganizationMailer
{
    public function for(Organization $organization): Mailer
    {
        if (! $organization->hasCustomMailer()) {
            return Mail::mailer();
        }

        $name = 'org_' . $organization->id;

        config([
            "mail.mailers.{$name}" => $this->smtpConfig($organization),
        ]);

        // Make sure a previously resolved instance with old settings isn't reused.
        Mail::purge($name);

        return Mail::mailer($name);
    }

    public function smtpConfig(Organization $organization): array
    {
        return [
            'transport' => 'smtp',
            // "ssl" means implicit TLS (smtps, usually port 465); "tls" uses STARTTLS on smtp.
            'scheme' => $organization->mail_encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $organization->mail_host,
            'port' => (int) ($organization->mail_port ?: ($organization->mail_encryption === 'ssl' ? 465 : 587)),
            'username' => $organization->mail_username,
            'password' => $organization->mail_password,
            'timeout' => 15,
        ];
    }

    /** From address/name for this organization's mail. */
    public function from(Organization $organization): array
    {
        return [
            'address' => $organization->mail_from_address ?: config('mail.from.address'),
            'name' => $organization->mail_from_name ?: $organization->name,
        ];
    }
}
