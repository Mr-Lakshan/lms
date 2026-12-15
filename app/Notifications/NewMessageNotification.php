<?php

namespace App\Notifications;

use App\Models\Message;
use Illuminate\Support\Str;

class NewMessageNotification extends LmsNotification
{
    public function __construct(public Message $message)
    {
    }

    public function type(): string { return 'new_message'; }

    public function icon(): string { return 'message'; }

    public function title(): string
    {
        return 'New message from ' . ($this->message->user->name ?? 'someone');
    }

    public function body(): ?string
    {
        $subject = $this->message->conversation->subject;

        return ($subject ? $subject . ': ' : '') . Str::limit($this->message->body, 140);
    }

    public function url(): string
    {
        return route('messages.show', $this->message->conversation_id);
    }

    public function mailLines(object $notifiable): array
    {
        return array_values(array_filter([
            $this->message->conversation->subject ? 'Subject: ' . $this->message->conversation->subject : null,
            Str::limit($this->message->body, 1000),
        ]));
    }

    public function actionText(): string { return 'Reply'; }
}
