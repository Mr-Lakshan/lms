<?php

namespace App\Notifications;

use App\Models\LiveClass;
use App\Support\Regional;

class LiveClassReminderNotification extends LmsNotification
{
    public function __construct(public LiveClass $class)
    {
    }

    public function type(): string { return 'live_class_reminder'; }

    public function icon(): string { return 'video'; }

    public function title(): string
    {
        return 'Starting soon: ' . $this->class->title;
    }

    public function body(): ?string
    {
        return $this->class->course->title . ' · ' . Regional::time($this->class->starts_at) . ' on ' . $this->class->platformName();
    }

    public function url(): string
    {
        return route('student.live-classes.show', $this->class);
    }

    public function mailLines(object $notifiable): array
    {
        return [
            'Course: ' . $this->class->course->title,
            'Starts: ' . Regional::datetime($this->class->starts_at),
            'Join from the LMS so your attendance is recorded.',
        ];
    }

    public function actionText(): string { return 'Join the class'; }
}
