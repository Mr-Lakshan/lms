<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Assignment extends Model
{
    public const DISK = 'local';

    public const SUBMISSION_TYPES = [
        'file' => 'File upload',
        'text' => 'Written answer',
        'text_file' => 'Written answer and/or file',
        'link' => 'Link (URL)',
    ];

    protected $fillable = [
        'course_id', 'lesson_id', 'created_by', 'title', 'instructions',
        'resource_path', 'resource_name', 'resource_size',
        'submission_type', 'allowed_extensions', 'max_file_kb', 'max_files',
        'max_marks', 'pass_marks', 'rubric',
        'due_at', 'allow_late', 'late_until', 'late_penalty_percent', 'allow_resubmission',
        'is_published',
    ];

    protected $casts = [
        'due_at' => 'datetime',
        'late_until' => 'datetime',
        'allow_late' => 'boolean',
        'allow_resubmission' => 'boolean',
        'is_published' => 'boolean',
        'max_marks' => 'integer',
        'pass_marks' => 'integer',
        'max_files' => 'integer',
        'max_file_kb' => 'integer',
        'late_penalty_percent' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Assignment $assignment) {
            $assignment->deleteResource();
            foreach ($assignment->submissions as $submission) {
                $submission->deleteFiles();
            }
        });
    }

    /* ---------- Relations ---------- */

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submissions()
    {
        return $this->hasMany(AssignmentSubmission::class);
    }

    public function submissionFor(?User $user): ?AssignmentSubmission
    {
        return $user ? $this->submissions()->where('user_id', $user->id)->first() : null;
    }

    /* ---------- Scopes ---------- */

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    /** Published assignments inside published lessons of published chapters. */
    public function scopeVisible($query)
    {
        return $query->where('is_published', true)
            ->whereHas('lesson', fn ($l) => $l->where('is_published', true)->where('content_type', 'assignment')
                ->whereHas('chapter', fn ($c) => $c->where('is_published', true)));
    }

    /* ---------- Submission rules ---------- */

    public function acceptsText(): bool
    {
        return in_array($this->submission_type, ['text', 'text_file'], true);
    }

    public function acceptsFiles(): bool
    {
        return in_array($this->submission_type, ['file', 'text_file'], true);
    }

    public function acceptsLink(): bool
    {
        return $this->submission_type === 'link';
    }

    /** @return array<int,string> */
    public function extensions(): array
    {
        $list = $this->allowed_extensions ?: config('lms.assignments.default_extensions');

        return collect(explode(',', (string) $list))
            ->map(fn ($e) => strtolower(trim($e, " .\t\n")))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function isPastDue(?Carbon $at = null): bool
    {
        return $this->due_at !== null && ($at ?? now())->gt($this->due_at);
    }

    /** Closed = no more submissions accepted (due date passed and late work not allowed / late window over). */
    public function isClosed(?Carbon $at = null): bool
    {
        $at ??= now();

        if (! $this->isPastDue($at)) {
            return false;
        }

        if (! $this->allow_late) {
            return true;
        }

        return $this->late_until !== null && $at->gt($this->late_until);
    }

    /**
     * Can this student submit (or resubmit) right now?
     *
     * @return array{ok: bool, reason: ?string}
     */
    public function canSubmit(?AssignmentSubmission $submission, ?Carbon $at = null): array
    {
        if ($submission?->isGraded()) {
            return ['ok' => false, 'reason' => 'This assignment has been graded.'];
        }

        // Work returned for revision can always be sent back, even after the due date.
        if ($submission?->isReturned()) {
            return ['ok' => true, 'reason' => null];
        }

        if ($this->isClosed($at)) {
            return ['ok' => false, 'reason' => 'The deadline for this assignment has passed.'];
        }

        if ($submission && ! $this->allow_resubmission) {
            return ['ok' => false, 'reason' => 'You have already submitted this assignment.'];
        }

        return ['ok' => true, 'reason' => null];
    }

    /* ---------- Display helpers ---------- */

    public function getSubmissionTypeLabelAttribute(): string
    {
        return self::SUBMISSION_TYPES[$this->submission_type] ?? ucfirst((string) $this->submission_type);
    }

    /** Instructions as safe HTML: escaped, line breaks kept, links clickable. */
    public function getInstructionsHtmlAttribute(): string
    {
        $escaped = e((string) $this->instructions);
        $linked = preg_replace(
            '~(https?://[^\s<>"\']+)~i',
            '<a href="$1" target="_blank" rel="noopener noreferrer nofollow" class="text-primary-700 underline break-all">$1</a>',
            $escaped
        );

        return nl2br($linked);
    }

    public function getResourceUrlAttribute(): ?string
    {
        return $this->resource_path ? route('assignments.resource', $this) : null;
    }

    public function deleteResource(): void
    {
        if ($this->resource_path) {
            Storage::disk(self::DISK)->delete($this->resource_path);
        }
    }

    public static function formatKb(int $kb): string
    {
        return $kb >= 1024 ? rtrim(rtrim(number_format($kb / 1024, 1), '0'), '.') . ' MB' : $kb . ' KB';
    }
}
