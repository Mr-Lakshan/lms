<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'organization_id',
        'name',
        'email',
        'password',
        'role',
        'phone',
        'avatar',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'notification_preferences' => 'array',
            'points' => 'integer',
            'last_active_on' => 'date',
            'phone' => 'encrypted',   // Phase 14.1: personal data encrypted at rest
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    // Relationships
    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function quizAttempts()
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function enrolledCourses()
    {
        return $this->belongsToMany(Course::class, 'enrollments')
            ->withPivot(['status', 'progress_percentage', 'enrolled_at', 'completed_at'])
            ->withTimestamps();
    }

    public function lessonProgress()
    {
        return $this->hasMany(LessonProgress::class);
    }

    public function certificates()
    {
        return $this->hasMany(Certificate::class);
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar ? \Illuminate\Support\Facades\Storage::url($this->avatar) : null;
    }

    public function getInitialsAttribute(): string
    {
        $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
        $initials = mb_substr($parts[0] ?? '', 0, 1) . mb_substr(count($parts) > 1 ? end($parts) : '', 0, 1);

        return mb_strtoupper($initials ?: mb_substr((string) $this->name, 0, 2));
    }

    public function conversations()
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->withPivot('last_read_at', 'last_read_message_id')
            ->withTimestamps();
    }

    public function assignmentSubmissions()
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    /** Quiz attempts + assignment submissions waiting for this teacher/admin to grade. */
    public function pendingGradingCount(): int
    {
        if (! in_array($this->role, ['org_admin', 'teacher'], true)) {
            return 0;
        }

        if (! $this->hasPermission('grading')) {
            return 0;
        }
        $courseIds = Course::manageableBy($this)->pluck('id');

        return QuizAttempt::pendingReview()->whereHas('quiz', fn ($q) => $q->whereIn('course_id', $courseIds))->count()
            + AssignmentSubmission::where('status', 'submitted')->whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))->count();
    }

    /** Open assignments a student still has to hand in (not submitted, or returned for changes). */
    public function assignmentsToDoCount(): int
    {
        $courseIds = Enrollment::where('user_id', $this->id)->where('status', 'active')->pluck('course_id');
        if ($courseIds->isEmpty()) {
            return 0;
        }

        return Assignment::visible()
            ->whereIn('course_id', $courseIds)
            ->get(['id', 'course_id', 'due_at', 'allow_late', 'late_until'])
            ->load(['submissions' => fn ($q) => $q->where('user_id', $this->id)])
            ->filter(function (Assignment $a) {
                $sub = $a->submissions->first();
                return $sub ? $sub->isReturned() : ! $a->isClosed();
            })
            ->count();
    }

    /** Conversations with a message from someone else that this user hasn't read yet. */
    public function unreadConversationsCount(): int
    {
        return Conversation::query()
            ->join('conversation_participants as cp', 'cp.conversation_id', '=', 'conversations.id')
            ->where('cp.user_id', $this->id)
            // Unread = a message from someone else newer than the last one I've seen.
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('messages')
                ->whereColumn('messages.conversation_id', 'conversations.id')
                ->where('messages.user_id', '!=', $this->id)
                ->whereRaw('messages.id > COALESCE(cp.last_read_message_id, 0)'))
            ->count();
    }

    /** Courses this user is the assigned teacher of. */
    public function taughtCourses()
    {
        return $this->hasMany(Course::class, 'teacher_id');
    }

    /** Org admins and teachers can be assigned as a course's teacher. */
    public function canTeach(): bool
    {
        return in_array($this->role, ['org_admin', 'teacher'], true);
    }

    // Role Check Methods
    /** Staff role (Phase 14.1); teachers without one use the organization's built-in Teacher role. */
    public function staffRole()
    {
        return $this->belongsTo(StaffRole::class);
    }

    /** Teacher permissions worked out once per request (see StaffPermissions::forTeacher). */
    public ?array $permissionMemo = null;

    /** Fine-grained permission check (see App\Support\StaffPermissions). Admins always pass. */
    public function hasPermission(string $permission): bool
    {
        return \App\Support\StaffPermissions::allows($this, $permission);
    }

    public function isSuperAdmin()
    {
        return $this->role === 'super_admin';
    }

    public function isOrgAdmin()
    {
        return $this->role === 'org_admin';
    }

    public function isTeacher()
    {
        return $this->role === 'teacher';
    }

    public function isStudent()
    {
        return $this->role === 'student';
    }

    /* ---------------- Gamification (Phase 13.1) ---------------- */

    public function pointTransactions()
    {
        return $this->hasMany(PointTransaction::class);
    }

    public function badges()
    {
        return $this->belongsToMany(Badge::class, 'user_badges')->withPivot('awarded_at', 'awarded_by', 'note');
    }

    public function redemptions()
    {
        return $this->hasMany(RewardRedemption::class);
    }

    /** Points available to spend on rewards (earned minus spent). */
    public function pointsBalance(): int
    {
        return (int) $this->pointTransactions()->sum('points');
    }

    /* ---------------- Payments (Phase 13.3) ---------------- */

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    /** An active plan of this student that includes the course, if any. */
    public function activeSubscriptionFor(Course $course): ?Subscription
    {
        return $this->subscriptions()->active()->with('plan')->get()->first(fn (Subscription $s) => $s->covers($course));
    }
}
