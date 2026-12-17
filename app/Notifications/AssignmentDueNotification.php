<?php

namespace App\Notifications;

use App\Models\Assignment;

class AssignmentDueNotification extends LmsNotification
{
    public function __construct(public Assignment $assignment)
    {
    }

    public function type(): string { return 'assignment_due'; }

    public function icon(): string { return 'clock'; }

    public function title(): string
    {
        return 'Due soon: ' . $this->assignment->title;
    }

    public function body(): ?string
    {
        return $this->assignment->course->title . ' · due ' . \App\Support\Regional::format($this->assignment->due_at, 'D, M j \a\t g:i A');
    }

    public function url(): string
    {
        return route('student.courses.lesson', [$this->assignment->course_id, $this->assignment->lesson_id]) . '#submission';
    }

    public function toArray(object $notifiable): array
    {
        return parent::toArray($notifiable) + ['assignment_id' => $this->assignment->id];
    }

    public function actionText(): string { return 'Hand it in'; }
}
