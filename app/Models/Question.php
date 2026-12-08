<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Question extends Model
{
    use HasFactory;

    public const TYPES = ['multiple_choice', 'true_false', 'short_answer', 'essay'];
    public const MANUAL_TYPES = ['short_answer', 'essay'];
    public const DIFFICULTIES = ['easy', 'medium', 'hard'];

    protected $fillable = [
        'quiz_id',
        'type',
        'category',
        'difficulty',
        'question_text',
        'explanation',
        'image',
        'points',
        'order',
        'options',
        'correct_answers',
        'sample_answer',
    ];

    protected $casts = [
        'options' => 'array',
        'correct_answers' => 'array',
        'points' => 'integer',
        'order' => 'integer',
    ];

    protected $attributes = [
        'difficulty' => 'medium',
    ];

    /* ==================== RELATIONSHIPS ==================== */

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }

    public function responses()
    {
        return $this->hasMany(QuestionResponse::class);
    }

    /* ==================== TYPE HELPERS ==================== */

    public function isMultipleChoice()
    {
        return $this->type === 'multiple_choice';
    }

    public function isTrueFalse()
    {
        return $this->type === 'true_false';
    }

    public function isShortAnswer()
    {
        return $this->type === 'short_answer';
    }

    public function isEssay()
    {
        return $this->type === 'essay';
    }

    /** Short answer and essay questions are graded by a person. */
    public function needsManualGrading()
    {
        return in_array($this->type, self::MANUAL_TYPES, true);
    }

    /** Multiple choice with more than one correct option ("select all that apply"). */
    public function allowsMultipleAnswers(): bool
    {
        return $this->isMultipleChoice() && is_array($this->correct_answers) && count($this->correct_answers) > 1;
    }

    public function getTypeLabelAttribute()
    {
        return config('lms.questions.types.' . $this->type, ucfirst(str_replace('_', ' ', $this->type)));
    }

    public function getDifficultyLabelAttribute()
    {
        return config('lms.questions.difficulties.' . $this->difficulty, ucfirst((string) $this->difficulty));
    }

    public function getImageUrlAttribute()
    {
        return $this->image ? Storage::url($this->image) : null;
    }

    /**
     * Check if answer is correct (auto-gradable questions only).
     * Returns null for manually graded questions.
     */
    public function checkAnswer($userAnswer)
    {
        if ($this->needsManualGrading()) {
            return null;
        }

        if ($this->isTrueFalse()) {
            if ($userAnswer === null || $userAnswer === '') {
                return false;
            }
            return strtolower((string) $userAnswer) === strtolower((string) ($this->correct_answers[0] ?? ''));
        }

        if ($this->isMultipleChoice()) {
            // Options are stored by index; normalise to ints so "1" and 1 compare equal.
            $correct = array_map('intval', (array) $this->correct_answers);
            sort($correct);

            if (count($correct) === 1) {
                if (is_array($userAnswer)) {
                    $userAnswer = $userAnswer[0] ?? null;
                }
                return $userAnswer !== null && $userAnswer !== '' && (int) $userAnswer === $correct[0];
            }

            if (!is_array($userAnswer)) {
                return false;
            }

            $given = array_values(array_unique(array_map('intval', $userAnswer)));
            sort($given);

            return $given === $correct;
        }

        return false;
    }

    /* ==================== FILE DELETION ==================== */

    protected static function booted()
    {
        static::deleting(function ($question) {
            if ($question->image) {
                Storage::disk('public')->delete($question->image);
                Media::where('path', $question->image)->delete();
            }
        });
    }

    /* ==================== SCOPES ==================== */

    public function scopeOrdered($query)
    {
        return $query->orderBy('order');
    }

    public function scopeOfType($query, $type)
    {
        return $query->where('type', $type);
    }

    public function scopeInCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    public function scopeOfDifficulty($query, $difficulty)
    {
        return $query->where('difficulty', $difficulty);
    }
}
