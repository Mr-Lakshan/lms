<?php

namespace App\Notifications;

use App\Mail\NotificationMail;
use Illuminate\Mail\Mailable;
use App\Notifications\Channels\OrganizationMailChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Base class for LMS notifications: in-app (database) + email through the
 * organization's own SMTP, each switched on/off by the user's preferences.
 */
abstract class LmsNotification extends Notification
{
    use Queueable;

    abstract public function type(): string;

    abstract public function title(): string;

    abstract public function url(): string;

    public function body(): ?string
    {
        return null;
    }

    /** Icon key used by the bell: message, announcement, grade, course, certificate, assignment, forum, clock. */
    public function icon(): string
    {
        return 'bell';
    }

    /** Some notifications only email when asked (e.g. announcements). */
    protected function mailAllowed(): bool
    {
        return true;
    }

    public function via(object $notifiable): array
    {
        $channels = [];

        if (NotificationTypes::wants($notifiable, $this->type(), 'database')) {
            $channels[] = 'database';
        }

        if ($this->mailAllowed() && $notifiable->email && $notifiable->is_active && NotificationTypes::wants($notifiable, $this->type(), 'mail')) {
            $channels[] = OrganizationMailChannel::class;
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type(),
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->url(),
            'icon' => $this->icon(),
        ];
    }

    /* ---------- Email ---------- */

    public function mailSubject(): string
    {
        return $this->title();
    }

    /** @return array<int,string> paragraphs */
    public function mailLines(object $notifiable): array
    {
        return array_values(array_filter([$this->body()]));
    }

    public function actionText(): string
    {
        return 'Open';
    }

    public function toOrgMail(object $notifiable): Mailable
    {
        return new NotificationMail($this, $notifiable);
    }
}
