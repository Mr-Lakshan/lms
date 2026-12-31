<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Quiz extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'lesson_id',
        'title',
        'description',
        'instructions',
        'time_limit',
        'passing_score',
        'max_attempts',
        'show_correct_answers',
        'randomize_questions',
        'randomize_options',
        'question_pool_size',
        'is_published',
    ];

    protected $casts = [
        'time_limit' => 'integer',
        'passing_score' => 'integer',
        'max_attempts' => 'integer',
        'question_pool_size' => 'integer',
        'show_correct_answers' => 'boolean',
        'randomize_questions' => 'boolean',
        'randomize_options' => 'boolean',
        'is_published' => 'boolean',
    ];

    protected static function booted()
    {
        // Lesson quizzes always carry their course_id too, so scoping by course/org is one join.
        static::saving(function (Quiz $quiz) {
            if (! $quiz->course_id && $quiz->lesson_id) {
                $quiz->course_id = Lesson::with('chapter')->find($quiz->lesson_id)?->chapter?->course_id;
            }
        });
    }

    /* ==================== RELATIONSHIPS ==================== */

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function questions()
    {
        return $this->hasMany(Question::class)->orderBy('order');
    }

    public function attempts()
    {
        return $this->hasMany(QuizAttempt::class);
    }

    /* ==================== SCOPES ==================== */

    public function scopeForOrganization($query, $organizationId)
    {
        return $query->whereHas('course', fn ($q) => $q->where('organization_id', $organizationId));
    }

    /* ==================== HELPER METHODS ==================== */

    /** The course this quiz belongs to (works for lesson and course-level quizzes). */
    public function resolveCourse(): ?Course
    {
        return $this->course ?? $this->lesson?->chapter?->course;
    }

    public function organizationId(): ?int
    {
        return $this->resolveCourse()?->organization_id;
    }

    public function isCourseLevel(): bool
    {
        return is_null($this->lesson_id);
    }

    public function getTotalPointsAttribute()
    {
        return $this->questions->sum('points');
    }

    public function getQuestionsCountAttribute()
    {
        // Use withCount('questions') when the query did that, instead of loading every question.
        if (array_key_exists('questions_count', $this->attributes)) {
            return (int) $this->attributes['questions_count'];
        }

        return $this->relationLoaded('questions') ? $this->questions->count() : $this->questions()->count();
    }

    /** How many questions each attempt shows (pool size, capped by the number of questions). */
    public function getQuestionsPerAttemptAttribute(): int
    {
        $total = $this->questions->count();

        return $this->question_pool_size ? min($this->question_pool_size, $total) : $total;
    }

    public function usesQuestionPool(): bool
    {
        return $this->question_pool_size && $this->question_pool_size < $this->questions->count();
    }

    /**
     * Pick the question ids for a new attempt. Uses a random pool when configured,
     * then applies the "randomize order" setting. Deterministic for a given seed.
     */
    public function drawQuestionIds(int $seed): array
    {
        $ids = $this->questions->pluck('id')->all();

        mt_srand($seed);

        if ($this->usesQuestionPool()) {
            shuffle($ids);
            $ids = array_slice($ids, 0, $this->question_pool_size);

            if (! $this->randomize_questions) {
                // Keep the builder's order for the drawn questions.
                $order = array_flip($this->questions->pluck('id')->all());
                usort($ids, fn ($a, $b) => $order[$a] <=> $order[$b]);
            }
        }

        if ($this->randomize_questions) {
            shuffle($ids);
        }

        mt_srand();

        return array_values($ids);
    }

    public function isPublished()
    {
        return $this->is_published;
    }

    public function getFormattedTimeLimitAttribute()
    {
        if (!$this->time_limit) {
            return 'No time limit';
        }

        $hours = floor($this->time_limit / 60);
        $minutes = $this->time_limit % 60;

        if ($hours > 0) {
            return $minutes > 0 ? "{$hours}h {$minutes}m" : "{$hours}h";
        }

        return "{$minutes}m";
    }

    public function userAttempts($userId)
    {
        return $this->attempts()->where('user_id', $userId)->get();
    }

    public function userBestScore($userId)
    {
        return $this->attempts()
            ->where('user_id', $userId)
            ->where('status', 'graded')
            ->max('percentage');
    }

    /** Submitted attempts (awaiting review or fully graded). */
    public function submittedAttemptsCount($userId): int
    {
        return $this->attempts()
            ->where('user_id', $userId)
            ->whereIn('status', ['completed', 'graded'])
            ->count();
    }

    public function canUserAttempt($userId)
    {
        if (!$this->max_attempts) {
            return true; // Unlimited attempts
        }

        return $this->submittedAttemptsCount($userId) < $this->max_attempts;
    }

    public function hasManualQuestions(): bool
    {
        return $this->questions->contains(fn (Question $q) => $q->needsManualGrading());
    }
}
