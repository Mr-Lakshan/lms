<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Enrollment extends Model
{
    use HasFactory;

    public const STATUSES = ['active', 'completed', 'dropped'];

    protected $fillable = [
        'user_id',
        'course_id',
        'enrolled_by',
        'amount_paid',
        'payment_id',
        'subscription_id',
        'status',
        'progress_percentage',
        'last_lesson_id',
        'last_accessed_at',
        'enrolled_at',
        'completed_at',
    ];

    protected $casts = [
        'progress_percentage' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'enrolled_at' => 'datetime',
        'completed_at' => 'datetime',
        'last_accessed_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function (Enrollment $enrollment) {
            $enrollment->enrolled_at ??= now();
            $enrollment->status ??= 'active';
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function lastLesson()
    {
        return $this->belongsTo(Lesson::class, 'last_lesson_id');
    }

    public function lessonProgress()
    {
        return $this->hasMany(LessonProgress::class);
    }

    public function certificate()
    {
        return $this->hasOne(Certificate::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    /** Active or completed: the student can open the course. */
    public function grantsAccess(): bool
    {
        if (! in_array($this->status, ['active', 'completed'], true)) {
            return false;
        }

        // Joined through a plan: open only while the plan runs (completed courses stay open).
        if ($this->subscription_id && $this->status !== 'completed') {
            return (bool) $this->subscription?->isActive();
        }

        return true;
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    /** Joined through a plan that has run out: renew to continue. */
    public function needsRenewal(): bool
    {
        return $this->subscription_id && $this->status === 'active' && ! $this->subscription?->isActive();
    }

    public function enrolledBy()
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /** Enrollments for courses in the given organization. */
    public function scopeForOrganization($query, $organizationId)
    {
        return $query->whereHas('course', fn ($q) => $q->where('organization_id', $organizationId));
    }
}
