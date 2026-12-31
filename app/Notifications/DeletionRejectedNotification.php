<?php

namespace App\Notifications;

use App\Models\DeletionRequest;

/** To the user: their account deletion request was declined. */
class DeletionRejectedNotification extends LmsNotification
{
    public function __construct(public DeletionRequest $request)
    {
    }

    public function type(): string { return 'privacy'; }

    public function icon(): string { return 'shield'; }

    public function title(): string
    {
        return 'Your account deletion request was declined';
    }

    public function body(): ?string
    {
        return $this->request->note ?: 'Contact your school if you have questions.';
    }

    public function url(): string
    {
        return route('privacy.show');
    }
}
