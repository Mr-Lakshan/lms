<?php

namespace App\Mail;

use App\Models\Announcement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AnnouncementMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Announcement $announcement, public array $sender = [])
    {
    }

    public function envelope(): Envelope
    {
        $prefix = $this->announcement->course?->title ?? $this->announcement->organization?->name;

        return new Envelope(
            from: ! empty($this->sender['address']) ? new \Illuminate\Mail\Mailables\Address($this->sender['address'], $this->sender['name'] ?? null) : null,
            subject: ($prefix ? "[{$prefix}] " : '') . $this->announcement->title,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.announcement');
    }
}
