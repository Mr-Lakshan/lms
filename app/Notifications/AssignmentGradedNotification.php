<?php

namespace App\Notifications;

use App\Models\AssignmentSubmission;

/** Sent when a submission is graded or returned for changes. */
class AssignmentGradedNotification extends LmsNotification
{
    public function __construct(public AssignmentSubmission $submission)
    {
    }

    public function type(): string { return 'assignment_graded'; }

    public function icon(): string { return 'grade'; }

    public function title(): string
    {
        $title = $this->submission->assignment->title;

        return $this->submission->isReturned()
            ? "Returned for changes: {$title}"
            : "Graded: {$title} ({$this->submission->score_label})";
    }

    public function body(): ?string
    {
        if ($this->submission->isReturned()) {
            return 'Read the feedback and submit again.';
        }

        return $this->submission->passed === false ? 'Not passed yet. See the feedback.' : 'Passed. See the feedback.';
    }

    public function url(): string
    {
        $a = $this->submission->assignment;

        return route('student.courses.lesson', [$a->course_id, $a->lesson_id]) . '#submission';
    }

    public function mailLines(object $notifiable): array
    {
        return array_values(array_filter([
            $this->body(),
            $this->submission->feedback ? "Feedback:\n" . $this->submission->feedback : null,
        ]));
    }

    public function actionText(): string { return 'View your assignment'; }
}
