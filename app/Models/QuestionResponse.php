<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuestionResponse extends Model
{
    use HasFactory;

    protected $fillable = [
        'quiz_attempt_id',
        'question_id',
        'answer',
        'selected_options',
        'is_correct',
        'points_earned',
        'feedback',
        'graded_by',
        'graded_at',
        'ai_review',
    ];

    protected $casts = [
        'selected_options' => 'array',
        'ai_review' => 'array',
        'is_correct' => 'boolean',
        'points_earned' => 'integer',
        'graded_at' => 'datetime',
    ];

    /* ==================== RELATIONSHIPS ==================== */

    public function quizAttempt()
    {
        return $this->belongsTo(QuizAttempt::class);
    }

    public function question()
    {
        return $this->belongsTo(Question::class);
    }

    public function grader()
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    /* ==================== HELPERS ==================== */

    /** The student's answer as stored (array for multi-select questions). */
    public function getGivenAnswerAttribute()
    {
        return $this->selected_options ?? $this->answer;
    }

    /** Manually graded question that nobody has marked yet. */
    public function isPendingReview(): bool
    {
        return $this->question && $this->question->needsManualGrading() && is_null($this->graded_at);
    }

    /**
     * Auto-grade objective questions. Short answer / essay are left for a person.
     */
    public function autoGrade()
    {
        $question = $this->question;

        if ($question->needsManualGrading()) {
            // Blank answers need no review: they score zero straight away.
            if (trim((string) $this->answer) === '') {
                $this->update([
                    'is_correct' => false,
                    'points_earned' => 0,
                    'graded_at' => now(),
                ]);
            }
            return;
        }

        $isCorrect = (bool) $question->checkAnswer($this->selected_options ?? $this->answer);

        $this->update([
            'is_correct' => $isCorrect,
            'points_earned' => $isCorrect ? $question->points : 0,
            'graded_at' => now(),
        ]);
    }

    /**
     * Record a manual grade (partial credit allowed).
     */
    public function grade(int $points, ?string $feedback, ?User $grader): void
    {
        $max = (int) $this->question->points;
        $points = max(0, min($points, $max));

        $this->update([
            'points_earned' => $points,
            'is_correct' => $points >= $max,
            'feedback' => $feedback !== null && trim($feedback) !== '' ? trim($feedback) : null,
            'graded_by' => $grader?->id,
            'graded_at' => now(),
        ]);
    }
}
