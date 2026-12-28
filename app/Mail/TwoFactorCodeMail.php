<?php

namespace App\Mail;

use App\Models\User;
use App\Services\OrganizationMailer;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sign-in code sent by email when the authenticator app isn't at hand. */
class TwoFactorCodeMail extends Mailable
{
    public function __construct(public User $user, public string $code, public int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        $organization = $this->user->organization;
        $from = $organization ? app(OrganizationMailer::class)->from($organization) : null;

        return new Envelope(
            from: ! empty($from['address']) ? new Address($from['address'], $from['name'] ?? null) : null,
            subject: 'Your sign-in code: ' . $this->code,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.two-factor-code');
    }
}
