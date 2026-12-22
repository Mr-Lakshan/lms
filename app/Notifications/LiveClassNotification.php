<?php

namespace App\Notifications;

use App\Models\LiveClass;
use App\Support\Regional;

/** Scheduled / changed / cancelled / recording added. */
class LiveClassNotification extends LmsNotification
{
    public function __construct(public LiveClass $class, public string $kind)
    {
    }

    public function type(): string { return 'live_class'; }

    public function icon(): string { return 'video'; }

    public function title(): string
    {
        $t = $this->class->title;

        return match ($this->kind) {
            'updated' => "Live class changed: {$t}",
            'cancelled' => "Live class cancelled: {$t}",
            'recording' => "Recording available: {$t}",
            default => "New live class: {$t}",
        };
    }

    public function body(): ?string
    {
        $when = $this->kind === 'recording' ? null : ' · ' . Regional::datetime($this->class->starts_at);

        return $this->class->course->title . $when . ($this->kind === 'cancelled' ? '' : ' · ' . $this->class->platformName());
    }

    public function url(): string
    {
        return route('student.live-classes.show', $this->class);
    }

    public function mailLines(object $notifiable): array
    {
        $lines = ['Course: ' . $this->class->course->title];
        if ($this->kind !== 'recording') {
            $lines[] = 'When: ' . Regional::datetime($this->class->starts_at) . ' (' . $this->class->duration_minutes . ' minutes)';
            if ($this->kind !== 'cancelled') {
                $lines[] = 'Where: ' . $this->class->platformName() . '. The Join button opens ' . LiveClass::JOIN_EARLY_MINUTES . ' minutes before the start.';
            }
        }

        return $lines;
    }

    public function actionText(): string
    {
        return $this->kind === 'recording' ? 'Watch the recording' : 'Open the live class';
    }
}
