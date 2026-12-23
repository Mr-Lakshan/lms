<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class AssignmentSubmission extends Model
{
    protected $fillable = [
        'assignment_id', 'user_id', 'enrollment_id', 'status',
        'text_answer', 'link_url', 'files', 'attempt', 'submitted_at', 'is_late',
        'marks_awarded', 'penalty_percent', 'final_marks', 'percentage', 'passed',
        'feedback', 'graded_by', 'graded_at', 'returned_at', 'ai_review',
    ];

    protected $casts = [
        'files' => 'array',
        'ai_review' => 'array',
        'submitted_at' => 'datetime',
        'graded_at' => 'datetime',
        'returned_at' => 'datetime',
        'is_late' => 'boolean',
        'passed' => 'boolean',
        'marks_awarded' => 'decimal:2',
        'final_marks' => 'decimal:2',
        'percentage' => 'decimal:2',
        'penalty_percent' => 'integer',
        'attempt' => 'integer',
    ];

    public function assignment()
    {
        return $this->belongsTo(Assignment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function grader()
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function scopeAwaitingGrading($query)
    {
        return $query->where('status', 'submitted');
    }

    public function isSubmitted(): bool
    {
        return $this->status === 'submitted';
    }

    public function isReturned(): bool
    {
        return $this->status === 'returned';
    }

    public function isGraded(): bool
    {
        return $this->status === 'graded';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'submitted' => 'Waiting for grading',
            'returned' => 'Returned for changes',
            'graded' => $this->passed === false ? 'Graded · not passed' : 'Graded',
            default => ucfirst($this->status),
        };
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'submitted' => 'bg-amber-100 text-amber-800',
            'returned' => 'bg-blue-100 text-blue-800',
            'graded' => $this->passed === false ? 'bg-red-100 text-red-800' : 'bg-green-100 text-green-800',
            default => 'bg-gray-100 text-gray-700',
        };
    }

    /** "45 / 50" style score, trimmed. */
    public function getScoreLabelAttribute(): ?string
    {
        if ($this->final_marks === null) {
            return null;
        }

        $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');

        return $fmt($this->final_marks) . ' / ' . $this->assignment->max_marks;
    }

    /** @return array<int, array{index:int, name:string, size:int, path:string}> */
    public function fileList(): array
    {
        return collect($this->files ?? [])->values()->map(fn ($f, $i) => [
            'index' => $i,
            'name' => $f['name'] ?? basename($f['path'] ?? 'file'),
            'size' => (int) ($f['size'] ?? 0),
            'path' => $f['path'] ?? '',
        ])->all();
    }

    public function deleteFiles(?array $files = null): void
    {
        foreach ($files ?? ($this->files ?? []) as $file) {
            if (! empty($file['path'])) {
                Storage::disk(Assignment::DISK)->delete($file['path']);
            }
        }
    }
}
