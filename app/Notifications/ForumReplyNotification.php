<?php

namespace App\Notifications;

use App\Models\ForumPost;
use Illuminate\Support\Str;

class ForumReplyNotification extends LmsNotification
{
    public function __construct(public ForumPost $post)
    {
    }

    public function type(): string { return 'forum_reply'; }

    public function icon(): string { return 'forum'; }

    public function title(): string
    {
        return ($this->post->author->name ?? 'Someone') . ' replied to "' . Str::limit($this->post->topic->title, 60) . '"';
    }

    public function body(): ?string
    {
        return $this->post->topic->course->title . ': ' . Str::limit($this->post->body, 120);
    }

    public function url(): string
    {
        return route('forum.show', $this->post->topic_id) . '#post-' . $this->post->id;
    }

    public function mailLines(object $notifiable): array
    {
        return [$this->post->topic->course->title, Str::limit($this->post->body, 1000)];
    }

    public function actionText(): string { return 'See the discussion'; }
}
