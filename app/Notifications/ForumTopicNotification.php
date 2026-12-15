<?php

namespace App\Notifications;

use App\Models\ForumTopic;
use Illuminate\Support\Str;

class ForumTopicNotification extends LmsNotification
{
    public function __construct(public ForumTopic $topic)
    {
    }

    public function type(): string { return 'forum_topic'; }

    public function icon(): string { return 'forum'; }

    public function title(): string
    {
        return 'New topic in ' . $this->topic->course->title . ': ' . Str::limit($this->topic->title, 70);
    }

    public function body(): ?string
    {
        return ($this->topic->author->name ?? 'A student') . ': ' . Str::limit($this->topic->body, 120);
    }

    public function url(): string
    {
        return route('forum.show', $this->topic);
    }

    public function actionText(): string { return 'Open the topic'; }
}
