<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line in a user's points history. Spending (rewards) is negative. */
class PointTransaction extends Model
{
    public const UPDATED_AT = null;

    /** Actions that count as "earned" (levels, leaderboard). Spending/refunds don't. */
    public const SPENDING = ['reward_redeemed', 'reward_refund'];

    public const LABELS = [
        'lesson_completed' => 'Completed a lesson',
        'quiz_passed' => 'Passed a quiz',
        'quiz_perfect' => 'Perfect quiz score',
        'assignment_on_time' => 'Handed in an assignment on time',
        'course_completed' => 'Completed a course',
        'forum_post' => 'Posted in a discussion',
        'forum_answer' => 'Reply marked as the answer',
        'live_class_attended' => 'Attended a live class',
        'badge' => 'Badge bonus',
        'manual' => 'Bonus from staff',
        'reward_redeemed' => 'Redeemed a reward',
        'reward_refund' => 'Reward request declined (points returned)',
    ];

    protected $fillable = [
        'user_id', 'organization_id', 'course_id', 'action', 'points',
        'subject_type', 'subject_id', 'description', 'awarded_by', 'created_at',
    ];

    protected $casts = ['points' => 'integer', 'created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function scopeEarning($query)
    {
        return $query->whereNotIn('action', self::SPENDING);
    }

    public function label(): string
    {
        return $this->description ?: (self::LABELS[$this->action] ?? ucfirst(str_replace('_', ' ', $this->action)));
    }
}
