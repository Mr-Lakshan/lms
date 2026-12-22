<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/** A scheduled live session (Zoom / Google Meet / Teams link) for one course. */
class LiveClass extends Model
{
    public const PLATFORMS = [
        'zoom' => 'Zoom',
        'google_meet' => 'Google Meet',
        'teams' => 'Microsoft Teams',
        'other' => 'Online meeting',
    ];

    /** Students can click "Join" this many minutes before the start. */
    public const JOIN_EARLY_MINUTES = 15;

    /** Joining more than this many minutes after the start counts as "late". */
    public const LATE_AFTER_MINUTES = 10;

    protected $fillable = [
        'organization_id', 'course_id', 'created_by', 'title', 'description', 'platform', 'join_url',
        'meeting_code', 'starts_at', 'duration_minutes', 'cancelled_at', 'recording_path', 'recording_url',
        'recording_added_at', 'reminder_sent_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'recording_added_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
        'duration_minutes' => 'integer',
    ];

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function attendances()
    {
        return $this->hasMany(LiveClassAttendance::class);
    }

    /* ---------------- Platform ---------------- */

    public static function detectPlatform(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return match (true) {
            str_ends_with($host, 'zoom.us') || str_ends_with($host, 'zoom.com') => 'zoom',
            $host === 'meet.google.com' => 'google_meet',
            str_contains($host, 'teams.microsoft.com') || str_contains($host, 'teams.live.com') => 'teams',
            default => 'other',
        };
    }

    public function platformName(): string
    {
        return self::PLATFORMS[$this->platform] ?? 'Online meeting';
    }

    /* ---------------- Timing ---------------- */

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->duration_minutes);
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    public function isLive(): bool
    {
        return ! $this->isCancelled() && now()->between($this->starts_at, $this->endsAt());
    }

    public function hasEnded(): bool
    {
        return now()->greaterThan($this->endsAt());
    }

    /** Students may join from 15 minutes before the start until the end. */
    public function canJoinNow(): bool
    {
        return ! $this->isCancelled()
            && now()->greaterThanOrEqualTo($this->starts_at->copy()->subMinutes(self::JOIN_EARLY_MINUTES))
            && ! $this->hasEnded();
    }

    /** upcoming | live | ended | cancelled */
    public function state(): string
    {
        return match (true) {
            $this->isCancelled() => 'cancelled',
            $this->isLive() => 'live',
            $this->hasEnded() => 'ended',
            default => 'upcoming',
        };
    }

    public function scopeUpcoming($query)
    {
        // Not ended yet. The end time depends on each row's duration, so allow the longest (8 h) and filter in PHP if needed.
        return $query->whereNull('cancelled_at')->where('starts_at', '>', now()->subHours(8));
    }

    /* ---------------- Recording ---------------- */

    public function hasRecording(): bool
    {
        return (bool) ($this->recording_path || $this->recording_url);
    }

    public function recordingFileUrl(): ?string
    {
        return $this->recording_path ? Storage::disk(config('lms.uploads.disk', 'public'))->url($this->recording_path) : null;
    }
}
