<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent to the old address just before a person's data is erased. */
class AccountDeletedMail extends Mailable
{
    public function __construct(public string $name, public string $organizationName)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your account has been deleted');
    }

    public function content(): Content
    {
        return new Content(text: 'emails.account-deleted');
    }
}
