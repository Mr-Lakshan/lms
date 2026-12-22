<?php

namespace App\Notifications;

use App\Models\Badge;

class BadgeEarnedNotification extends LmsNotification
{
    public function __construct(public Badge $badge)
    {
    }

    public function type(): string { return 'badge_earned'; }

    public function icon(): string { return 'trophy'; }

    public function title(): string
    {
        return 'New badge: ' . $this->badge->icon . ' ' . $this->badge->name;
    }

    public function body(): ?string
    {
        return $this->badge->description . ($this->badge->points_reward > 0 ? ' (+' . $this->badge->points_reward . ' points)' : '');
    }

    public function url(): string
    {
        return route('student.achievements') . '#badges';
    }

    public function actionText(): string { return 'See your badges'; }
}
