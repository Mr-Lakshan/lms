<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    /** Who an announcement is for. */
    public const AUDIENCES = [
        'everyone' => 'Everyone',
        'students' => 'All students',
        'teachers' => 'All teachers',
        'staff' => 'Staff (teachers and admins)',
        'course' => 'Students of a course',
    ];

    protected $fillable = [
        'organization_id',
        'course_id',
        'audience',
        'user_id',
        'title',
        'body',
        'is_pinned',
        'expires_at',
        'recipients_count',
        'emailed_count',
        'emailed_at',
    ];

    protected $casts = [
        'is_pinned' => 'boolean',
        'expires_at' => 'datetime',
        'recipients_count' => 'integer',
        'emailed_count' => 'integer',
        'emailed_at' => 'datetime',
    ];

    /* ==================== RELATIONS ==================== */

    public function course()
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function reads()
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /* ==================== HELPERS ==================== */

    public function isOrganizationWide(): bool
    {
        return $this->audience !== 'course';
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Short label: "Everyone", "All students", "Course: Python". */
    public function getAudienceLabelAttribute(): string
    {
        if ($this->audience === 'course') {
            return $this->course?->title ? 'Course: ' . $this->course->title : 'Course students';
        }

        return self::AUDIENCES[$this->audience] ?? ucfirst((string) $this->audience);
    }

    public function getAudienceColorAttribute(): string
    {
        return match ($this->audience) {
            'everyone' => 'bg-purple-100 text-purple-800',
            'teachers', 'staff' => 'bg-blue-100 text-blue-800',
            'course' => 'bg-teal-100 text-teal-800',
            default => 'bg-amber-100 text-amber-800',
        };
    }

    /** Roles this audience reaches (course = students of that course). */
    public static function rolesFor(string $audience): array
    {
        return match ($audience) {
            'everyone' => ['org_admin', 'teacher', 'student'],
            'teachers' => ['teacher'],
            'staff' => ['teacher', 'org_admin'],
            default => ['student'],
        };
    }

    /* ==================== SCOPES ==================== */

    public function scopeActive(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereNotNull('expires_at')->where('expires_at', '<=', now());
    }

    /** Announcements addressed to this user (any role), active or not. */
    public function scopeAddressedTo(Builder $query, User $user): Builder
    {
        $query->where('organization_id', $user->organization_id);

        $audiences = collect(['everyone', 'students', 'teachers', 'staff'])
            ->filter(fn ($a) => in_array($user->role, self::rolesFor($a), true))
            ->values()
            ->all();

        $courseIds = $user->role === 'student'
            ? Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])->pluck('course_id')
            : collect();

        return $query->where(function ($q) use ($audiences, $courseIds) {
            $q->whereIn('audience', $audiences ?: ['__none__']);
            if ($courseIds->isNotEmpty()) {
                $q->orWhere(fn ($c) => $c->where('audience', 'course')->whereIn('course_id', $courseIds));
            }
        });
    }

    /** What the user sees now: addressed to them and not expired. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->addressedTo($user)->active();
    }

    public function scopeUnreadBy(Builder $query, User $user): Builder
    {
        return $query->whereDoesntHave('reads', fn ($r) => $r->where('user_id', $user->id));
    }

    /** Pinned first, newest first. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderByDesc('is_pinned')->latest();
    }

    /* ==================== RECIPIENTS & READS ==================== */

    /** Active users this announcement goes to. */
    public function recipients()
    {
        $query = User::where('organization_id', $this->organization_id)
            ->whereIn('role', self::rolesFor($this->audience))
            ->where('is_active', true);

        if ($this->audience === 'course') {
            $query->whereIn('id', Enrollment::where('course_id', $this->course_id)
                ->whereIn('status', ['active', 'completed'])
                ->select('user_id'));
        }

        return $query;
    }

    public function isReadBy(User $user): bool
    {
        if ($this->relationLoaded('reads')) {
            return $this->reads->contains('user_id', $user->id);
        }

        return $this->reads()->where('user_id', $user->id)->exists();
    }

    public static function markRead(iterable $announcements, User $user): void
    {
        $now = now();
        $rows = collect($announcements)->map(fn ($a) => ['announcement_id' => $a->id, 'user_id' => $user->id, 'read_at' => $now])->values()->all();

        if ($rows) {
            AnnouncementRead::insertOrIgnore($rows);
        }
    }

    /** "Seen by X of Y" among current recipients. */
    public function readStats(): array
    {
        $recipientIds = $this->recipients()->pluck('id');
        $read = $this->reads()->whereIn('user_id', $recipientIds)->count();
        $total = $recipientIds->count();

        return ['read' => $read, 'total' => $total, 'percent' => $total ? (int) round($read / $total * 100) : 0];
    }

    /** Can this staff member edit / delete it? */
    public function isManageableBy(User $user): bool
    {
        if ($user->organization_id !== $this->organization_id) {
            return false;
        }

        if ($user->isOrgAdmin()) {
            return true;
        }

        return $user->role === 'teacher'
            && ($this->user_id === $user->id || ($this->audience === 'course' && $this->course?->isManageableBy($user)));
    }
}
