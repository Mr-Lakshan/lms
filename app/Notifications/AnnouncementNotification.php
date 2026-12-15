<?php

namespace App\Notifications;

use App\Mail\AnnouncementMail;
use App\Models\Announcement;
use App\Services\OrganizationMailer;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Str;

/** In-app always (per preferences); email only when the author ticked "send by email". */
class AnnouncementNotification extends LmsNotification
{
    public function __construct(public Announcement $announcement, public bool $email = false)
    {
    }

    public function type(): string { return 'announcement'; }

    public function icon(): string { return 'announcement'; }

    protected function mailAllowed(): bool { return $this->email; }

    public function title(): string
    {
        return $this->announcement->title;
    }

    public function body(): ?string
    {
        $from = $this->announcement->author->name ?? 'Staff';
        $where = $this->announcement->audience === 'course' && $this->announcement->course ? ' · ' . $this->announcement->course->title : '';

        return $from . $where . ': ' . Str::limit($this->announcement->body, 120);
    }

    public function url(): string
    {
        return route('announcements.inbox');
    }

    public function mailLines(object $notifiable): array
    {
        $a = $this->announcement;

        return array_values(array_filter([
            $a->body,
            '— ' . ($a->author->name ?? 'Staff') . ($a->audience === 'course' && $a->course ? ' · ' . $a->course->title : ''),
        ]));
    }

    public function actionText(): string { return 'See announcements'; }

    /** Keep the announcement's own email layout. */
    public function toOrgMail(object $notifiable): Mailable
    {
        $organization = $this->announcement->organization;

        return new AnnouncementMail($this->announcement, $organization ? app(OrganizationMailer::class)->from($organization) : []);
    }
}
