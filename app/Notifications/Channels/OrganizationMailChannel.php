<?php

namespace App\Notifications\Channels;

use App\Notifications\LmsNotification;
use App\Services\OrganizationMailer;
use Illuminate\Support\Facades\Mail;

/**
 * Sends a notification email through the user's organization SMTP (Settings → Email).
 * A failed email never breaks the action that triggered it.
 */
class OrganizationMailChannel
{
    public function __construct(private OrganizationMailer $mailer)
    {
    }

    public function send(object $notifiable, LmsNotification $notification): void
    {
        try {
            $organization = $notifiable->organization;
            $mailer = $organization ? $this->mailer->for($organization) : Mail::mailer();
            $mailer->to($notifiable->email, $notifiable->name)->send($notification->toOrgMail($notifiable));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
