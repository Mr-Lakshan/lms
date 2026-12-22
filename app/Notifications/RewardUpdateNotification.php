<?php

namespace App\Notifications;

use App\Models\RewardRedemption;

class RewardUpdateNotification extends LmsNotification
{
    public function __construct(public RewardRedemption $redemption)
    {
    }

    public function type(): string { return 'reward_update'; }

    public function icon(): string { return 'gift'; }

    public function title(): string
    {
        return $this->redemption->status === 'approved'
            ? 'Your reward "' . $this->redemption->reward_title . '" was approved'
            : 'Your reward request "' . $this->redemption->reward_title . '" was declined';
    }

    public function body(): ?string
    {
        $text = $this->redemption->status === 'approved' ? null : number_format($this->redemption->points) . ' points were returned to you.';

        return trim(($text ?? '') . ($this->redemption->admin_note ? ' ' . $this->redemption->admin_note : '')) ?: null;
    }

    public function url(): string
    {
        return route('student.rewards') . '#my-requests';
    }

    public function actionText(): string { return 'See your rewards'; }
}
