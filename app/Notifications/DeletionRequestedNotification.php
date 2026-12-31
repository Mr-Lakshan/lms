<?php

namespace App\Notifications;

use App\Models\DeletionRequest;

/** To org admins: someone asked for their account to be deleted. */
class DeletionRequestedNotification extends LmsNotification
{
    public function __construct(public DeletionRequest $request)
    {
    }

    public function type(): string { return 'privacy'; }

    public function icon(): string { return 'shield'; }

    public function title(): string
    {
        return ($this->request->user?->name ?? 'A user') . ' asked to delete their account';
    }

    public function body(): ?string
    {
        return $this->request->reason ? '"' . \Illuminate\Support\Str::limit($this->request->reason, 140) . '"' : 'Review the request.';
    }

    public function url(): string
    {
        return route('admin.privacy.index');
    }

    public function actionText(): string { return 'Review request'; }
}
