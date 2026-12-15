<?php

namespace App\Mail;

use App\Notifications\LmsNotification;
use App\Services\OrganizationMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public LmsNotification $notification, public object $recipient)
    {
    }

    public function envelope(): Envelope
    {
        $organization = $this->recipient->organization ?? null;
        $from = $organization ? app(OrganizationMailer::class)->from($organization) : null;
        $prefix = $organization?->name;

        return new Envelope(
            from: ! empty($from['address']) ? new Address($from['address'], $from['name'] ?? null) : null,
            subject: ($prefix ? "[{$prefix}] " : '') . $this->notification->mailSubject(),
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.notification', with: [
            'notification' => $this->notification,
            'recipient' => $this->recipient,
            'lines' => $this->notification->mailLines($this->recipient),
        ]);
    }
}
