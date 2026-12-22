<?php

namespace App\Notifications;

use App\Models\Subscription;
use App\Support\Regional;

class SubscriptionExpiringNotification extends LmsNotification
{
    public function __construct(public Subscription $subscription)
    {
    }

    public function type(): string { return 'subscription'; }

    public function icon(): string { return 'card'; }

    public function title(): string
    {
        return 'Your ' . $this->subscription->plan_name . ' plan ends ' . $this->subscription->ends_at->diffForHumans();
    }

    public function body(): ?string
    {
        return 'Renew before ' . Regional::date($this->subscription->ends_at) . ' to keep access to its courses.';
    }

    public function url(): string
    {
        return route('student.plans');
    }

    public function actionText(): string { return 'Renew your plan'; }
}
