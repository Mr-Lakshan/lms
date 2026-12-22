<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Badge extends Model
{
    /** criteria => [label, unit for "x of N", needs threshold] */
    public const CRITERIA = [
        'lessons_completed' => ['Lessons completed', 'lessons', true],
        'courses_completed' => ['Courses completed', 'courses', true],
        'quizzes_passed' => ['Quizzes passed', 'quizzes', true],
        'perfect_quizzes' => ['Perfect quiz scores (100%)', 'perfect scores', true],
        'assignments_on_time' => ['Assignments handed in on time', 'assignments', true],
        'forum_answers' => ['Replies marked as the answer', 'answers', true],
        'live_classes' => ['Live classes attended', 'classes', true],
        'streak_days' => ['Days in a row with learning activity', 'days', true],
        'points' => ['Points earned', 'points', true],
        'manual' => ['Given by staff', null, false],
    ];

    /** Point-transaction action that each automatic criterion counts. */
    public const COUNTS_ACTION = [
        'lessons_completed' => 'lesson_completed',
        'courses_completed' => 'course_completed',
        'quizzes_passed' => 'quiz_passed',
        'perfect_quizzes' => 'quiz_perfect',
        'assignments_on_time' => 'assignment_on_time',
        'forum_answers' => 'forum_answer',
        'live_classes' => 'live_class_attended',
    ];

    public const COLORS = ['amber', 'emerald', 'sky', 'violet', 'rose', 'orange', 'teal', 'slate'];

    public const ICONS = ['🏅', '🌱', '📚', '🎓', '🏆', '🧠', '💯', '⏰', '🤝', '🔥', '⭐', '🚀', '👑', '💎', '🎯', '🦉', '✍️', '🧩', '🌟', '🥇'];

    /** Created for every organization the first time gamification is used. */
    public const DEFAULTS = [
        ['first_lesson', 'First Steps', 'Complete your first lesson.', '🌱', 'emerald', 'lessons_completed', 1, 0],
        ['bookworm', 'Bookworm', 'Complete 25 lessons.', '📚', 'sky', 'lessons_completed', 25, 25],
        ['course_finisher', 'Course Finisher', 'Complete a course.', '🎓', 'violet', 'courses_completed', 1, 0],
        ['graduate', 'Graduate', 'Complete 5 courses.', '🏆', 'amber', 'courses_completed', 5, 100],
        ['quiz_whiz', 'Quiz Whiz', 'Pass 10 quizzes.', '🧠', 'rose', 'quizzes_passed', 10, 25],
        ['perfectionist', 'Perfectionist', 'Score 100% on a quiz.', '💯', 'orange', 'perfect_quizzes', 1, 0],
        ['punctual', 'Always On Time', 'Hand in 5 assignments on time.', '⏰', 'teal', 'assignments_on_time', 5, 25],
        ['helper', 'Helping Hand', 'Have 3 of your replies marked as the answer.', '🤝', 'sky', 'forum_answers', 3, 25],
        ['on_fire', 'On Fire', 'Learn 7 days in a row.', '🔥', 'orange', 'streak_days', 7, 50],
        ['thousand_club', '1000 Club', 'Earn 1,000 points.', '⭐', 'amber', 'points', 1000, 0],
    ];

    protected $fillable = [
        'organization_id', 'key', 'name', 'description', 'icon', 'color',
        'criteria', 'threshold', 'points_reward', 'is_active', 'sort',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'threshold' => 'integer',
        'points_reward' => 'integer',
    ];

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_badges')->withPivot('awarded_at', 'awarded_by', 'note');
    }

    public function isAutomatic(): bool
    {
        return $this->criteria !== 'manual';
    }

    public function criteriaText(): string
    {
        if (! $this->isAutomatic()) {
            return 'Given by staff';
        }
        [$label] = self::CRITERIA[$this->criteria] ?? [$this->criteria];

        return $label . ': ' . number_format((int) $this->threshold);
    }

    /** Tailwind classes for the round icon background. */
    public function colorClasses(): string
    {
        return match ($this->color) {
            'emerald' => 'bg-emerald-100 ring-emerald-200',
            'sky' => 'bg-sky-100 ring-sky-200',
            'violet' => 'bg-violet-100 ring-violet-200',
            'rose' => 'bg-rose-100 ring-rose-200',
            'orange' => 'bg-orange-100 ring-orange-200',
            'teal' => 'bg-teal-100 ring-teal-200',
            'slate' => 'bg-slate-100 ring-slate-200',
            default => 'bg-amber-100 ring-amber-200',
        };
    }
}
