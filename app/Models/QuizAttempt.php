<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class QuizAttempt extends Model
{
    use HasFactory;

    /**
     * Status flow:
     *  in_progress -> completed (submitted, waiting for manual grading) -> graded
     *  in_progress -> graded    (everything auto-graded)
     */
    protected $fillable = [
        'quiz_id',
        'user_id',
        'attempt_number',
        'started_at',
        'completed_at',
        'score',
        'max_score',
        'percentage',
        'passed',
        'answers',
        'question_ids',
        'feedback',
        'graded_by',
        'graded_at',
        'status',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'graded_at' => 'datetime',
        'score' => 'integer',
        'max_score' => 'integer',
        'percentage' => 'decimal:2',
        'passed' => 'boolean',
        'answers' => 'array',
        'question_ids' => 'array',
    ];

    /* ==================== RELATIONSHIPS ==================== */

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function responses()
    {
        return $this->hasMany(QuestionResponse::class);
    }

    public function grader()
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    /* ==================== SCOPES ==================== */

    public function scopePendingReview($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeSubmitted($query)
    {
        return $query->whereIn('status', ['completed', 'graded']);
    }

    public function scopeForOrganization($query, $organizationId)
    {
        return $query->whereHas('quiz.course', fn ($q) => $q->where('organization_id', $organizationId));
    }

    /* ==================== HELPER METHODS ==================== */

    public function isInProgress()
    {
        return $this->status === 'in_progress';
    }

    /** Submitted but still waiting for manual grading. */
    public function isCompleted()
    {
        return $this->status === 'completed';
    }

    public function isPendingReview()
    {
        return $this->status === 'completed';
    }

    public function isGraded()
    {
        return $this->status === 'graded';
    }

    public function getStatusLabelAttribute()
    {
        return match ($this->status) {
            'in_progress' => 'In progress',
            'completed' => 'Awaiting review',
            'graded' => 'Graded',
            default => ucfirst((string) $this->status),
        };
    }

    public function getTimeElapsedAttribute()
    {
        if (!$this->completed_at) {
            return Carbon::parse($this->started_at)->diffForHumans(null, true);
        }

        $seconds = (int) Carbon::parse($this->started_at)->diffInSeconds($this->completed_at);

        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;

        if ($hours > 0) {
            return "{$hours}h {$minutes}m {$secs}s";
        } elseif ($minutes > 0) {
            return "{$minutes}m {$secs}s";
        } else {
            return "{$secs}s";
        }
    }

    /**
     * Calculate and store the score.
     * If any short answer / essay response is still ungraded, the attempt stays
     * "completed" (awaiting review) and pass/fail is not decided yet.
     */
    public function calculateScore()
    {
        $this->loadMissing('responses.question', 'quiz');

        $totalPoints = 0;
        $earnedPoints = 0;
        $pending = false;

        foreach ($this->responses as $response) {
            $totalPoints += $response->question->points;
            $earnedPoints += $response->points_earned;

            if ($response->isPendingReview()) {
                $pending = true;
            }
        }

        $percentage = $totalPoints > 0 ? ($earnedPoints / $totalPoints) * 100 : 0;

        $this->update([
            'score' => $earnedPoints,
            'max_score' => $totalPoints,
            'percentage' => round($percentage, 2),
            'passed' => $pending ? null : $percentage >= $this->quiz->passing_score,
            'status' => $pending ? 'completed' : 'graded',
        ]);

        // Passing a quiz completes its lesson and can complete the course.
        if (! $pending) {
            try {
                app(\App\Services\ProgressService::class)->onQuizGraded($this);
            } catch (\Throwable $e) {
                report($e); // never block grading because of progress tracking
            }
        }

        return $this;
    }

    public function pendingResponsesCount(): int
    {
        $this->loadMissing('responses.question');

        return $this->responses->filter(fn ($r) => $r->isPendingReview())->count();
    }

    public function getGradeAttribute()
    {
        if ($this->percentage === null || $this->isInProgress()) {
            return 'N/A';
        }

        $pct = (float) $this->percentage;

        if ($pct >= 90) return 'A';
        if ($pct >= 80) return 'B';
        if ($pct >= 70) return 'C';
        if ($pct >= 60) return 'D';
        return 'F';
    }
}
