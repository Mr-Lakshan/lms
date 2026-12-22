<?php

namespace App\Notifications;

class LevelUpNotification extends LmsNotification
{
    public function __construct(public string $levelName, public int $levelNumber)
    {
    }

    public function type(): string { return 'level_up'; }

    public function icon(): string { return 'trophy'; }

    public function title(): string
    {
        return 'Level up! You are now Level ' . $this->levelNumber . ': ' . $this->levelName;
    }

    public function body(): ?string
    {
        return 'Keep learning to reach the next level.';
    }

    public function url(): string
    {
        return route('student.achievements');
    }

    public function actionText(): string { return 'See your progress'; }
}
