<?php

namespace App\Notifications;

use App\Models\Course;

class EnrolledNotification extends LmsNotification
{
    public function __construct(public Course $course)
    {
    }

    public function type(): string { return 'enrolled'; }

    public function icon(): string { return 'course'; }

    public function title(): string
    {
        return 'You have been enrolled in ' . $this->course->title;
    }

    public function body(): ?string
    {
        return $this->course->teacher ? 'Teacher: ' . $this->course->teacher->name : null;
    }

    public function url(): string
    {
        return route('student.courses.show', $this->course);
    }

    public function actionText(): string { return 'Start the course'; }
}
