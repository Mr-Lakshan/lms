<?php

namespace App\Notifications;

use App\Models\QuizAttempt;

class QuizNeedsGradingNotification extends LmsNotification
{
    public function __construct(public QuizAttempt $attempt)
    {
    }

    public function type(): string { return 'quiz_needs_grading'; }

    public function icon(): string { return 'assignment'; }

    public function title(): string
    {
        return ($this->attempt->user->name ?? 'A student') . ' submitted ' . $this->attempt->quiz->title;
    }

    public function body(): ?string
    {
        return 'Some answers need your grading.';
    }

    public function url(): string
    {
        return route('admin.grading.show', $this->attempt);
    }

    public function actionText(): string { return 'Grade it'; }
}
