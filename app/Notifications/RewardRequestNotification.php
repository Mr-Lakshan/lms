<?php

namespace App\Notifications;

use App\Models\RewardRedemption;

class RewardRequestNotification extends LmsNotification
{
    public function __construct(public RewardRedemption $redemption)
    {
    }

    public function type(): string { return 'reward_request'; }

    public function icon(): string { return 'gift'; }

    public function title(): string
    {
        return ($this->redemption->user->name ?? 'A student') . ' asked for "' . $this->redemption->reward_title . '"';
    }

    public function body(): ?string
    {
        return number_format($this->redemption->points) . ' points' . ($this->redemption->note ? ' · ' . $this->redemption->note : '');
    }

    public function url(): string
    {
        return route('admin.gamification.redemptions');
    }

    public function actionText(): string { return 'Review the request'; }
}
