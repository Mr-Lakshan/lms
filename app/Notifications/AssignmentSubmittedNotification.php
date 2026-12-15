<?php

namespace App\Notifications;

use App\Models\AssignmentSubmission;

class AssignmentSubmittedNotification extends LmsNotification
{
    public function __construct(public AssignmentSubmission $submission)
    {
    }

    public function type(): string { return 'assignment_submitted'; }

    public function icon(): string { return 'assignment'; }

    public function title(): string
    {
        return ($this->submission->user->name ?? 'A student') . ($this->submission->attempt > 1 ? ' resubmitted ' : ' submitted ') . $this->submission->assignment->title;
    }

    public function body(): ?string
    {
        return $this->submission->assignment->course->title . ($this->submission->is_late ? ' · late' : '');
    }

    public function url(): string
    {
        return route('admin.assignments.submissions.show', $this->submission);
    }

    public function actionText(): string { return 'Grade it'; }
}
