<?php

namespace App\Notifications;

use App\Models\QuizAttempt;

class QuizGradedNotification extends LmsNotification
{
    public function __construct(public QuizAttempt $attempt)
    {
    }

    public function type(): string { return 'quiz_graded'; }

    public function icon(): string { return 'grade'; }

    public function title(): string
    {
        $pct = rtrim(rtrim(number_format((float) $this->attempt->percentage, 1), '0'), '.');

        return 'Quiz graded: ' . $this->attempt->quiz->title . " ({$pct}%)";
    }

    public function body(): ?string
    {
        return $this->attempt->passed ? 'You passed.' : 'Not passed yet.';
    }

    public function url(): string
    {
        return route('quizzes.result', $this->attempt);
    }

    public function actionText(): string { return 'See your result'; }
}
