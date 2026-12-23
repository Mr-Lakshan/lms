<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Student submissions and teacher grading for assignments.
 *
 * Rules
 *  - Late = submitted after the due date. Late work is accepted when "allow late" is on
 *    (optionally only until "late_until"); otherwise the assignment closes at the due date.
 *  - The late penalty (% of the marks awarded) is applied when grading; the teacher can waive it.
 *  - Students can resubmit until graded when resubmission is allowed. Work the teacher
 *    "returns for changes" can always be resubmitted.
 *  - Graded + passed (final marks ≥ pass marks, or any grade when no pass mark) completes the lesson.
 */
class AssignmentService
{
    public function __construct(private ProgressService $progress)
    {
    }

    /**
     * @param  array{text_answer?:?string, link_url?:?string, files?:array<int,UploadedFile>, remove_files?:array<int,int|string>}  $data
     */
    public function submit(Assignment $assignment, User $student, array $data): AssignmentSubmission
    {
        $submission = $assignment->submissionFor($student);
        $check = $assignment->canSubmit($submission);

        if (! $check['ok']) {
            throw ValidationException::withMessages(['submission' => $check['reason']]);
        }

        // Keep existing files except those removed, then add new ones.
        $existing = collect($submission?->files ?? [])->values();
        $remove = collect($data['remove_files'] ?? [])->map(fn ($i) => (int) $i)->all();
        $removed = $existing->filter(fn ($f, $i) => in_array($i, $remove, true))->values()->all();
        $kept = $existing->reject(fn ($f, $i) => in_array($i, $remove, true))->values();

        $newFiles = $assignment->acceptsFiles() ? array_values(array_filter($data['files'] ?? [])) : [];

        if ($kept->count() + count($newFiles) > $assignment->max_files) {
            throw ValidationException::withMessages([
                'files' => "You can attach up to {$assignment->max_files} " . Str::plural('file', $assignment->max_files) . '.',
            ]);
        }

        $text = $assignment->acceptsText() ? trim((string) ($data['text_answer'] ?? '')) : '';
        $link = $assignment->acceptsLink() ? trim((string) ($data['link_url'] ?? '')) : '';
        $hasFiles = $kept->count() + count($newFiles) > 0;

        $message = match ($assignment->submission_type) {
            'text' => $text === '' ? 'Please write your answer.' : null,
            'file' => ! $hasFiles ? 'Please attach a file.' : null,
            'link' => $link === '' ? 'Please enter the link to your work.' : null,
            default => ($text === '' && ! $hasFiles) ? 'Write an answer or attach a file.' : null,
        };
        if ($message) {
            throw ValidationException::withMessages(['submission' => $message]);
        }

        $stored = [];
        foreach ($newFiles as $file) {
            $stored[] = $this->storeFile($assignment, $student, $file);
        }

        $enrollment = $this->progress->enrollmentFor($student, $assignment->course);

        $submission = DB::transaction(function () use ($assignment, $student, $submission, $kept, $stored, $text, $link, $enrollment) {
            $submission ??= new AssignmentSubmission(['assignment_id' => $assignment->id, 'user_id' => $student->id, 'attempt' => 0]);

            $submission->fill([
                'enrollment_id' => $enrollment?->id,
                'status' => 'submitted',
                'text_answer' => $text !== '' ? $text : null,
                'link_url' => $link !== '' ? $link : null,
                'files' => $kept->concat($stored)->values()->all(),
                'attempt' => $submission->attempt + 1,
                'submitted_at' => now(),
                'is_late' => $assignment->isPastDue(),
                // A new submission clears any earlier grade.
                'marks_awarded' => null,
                'penalty_percent' => 0,
                'final_marks' => null,
                'percentage' => null,
                'passed' => null,
                'graded_at' => null,
                'ai_review' => null,   // an AI suggestion was for the previous version
            ])->save();

            return $submission;
        });

        $submission->deleteFiles($removed);

        // Points for handing in on time (once per assignment).
        if (! $submission->is_late) {
            app(GamificationService::class)->award($student, 'assignment_on_time', $assignment, $assignment->course_id);
        }

        // Tell the course teacher there's work to grade.
        $teacher = $assignment->course->teacher;
        if ($teacher && $teacher->is_active && $teacher->id !== $student->id) {
            $teacher->notify(new \App\Notifications\AssignmentSubmittedNotification($submission->fresh()->load('user', 'assignment.course')));
        }

        if ($enrollment) {
            $enrollment->update(['last_accessed_at' => now()]);
        }

        return $submission->fresh();
    }

    public function grade(AssignmentSubmission $submission, User $grader, float $marks, ?string $feedback, bool $waivePenalty = false): AssignmentSubmission
    {
        $assignment = $submission->assignment;
        $marks = max(0, min($marks, (float) $assignment->max_marks));

        $penalty = $submission->is_late && ! $waivePenalty ? (int) $assignment->late_penalty_percent : 0;
        $final = round($marks * (100 - $penalty) / 100, 2);

        $submission->update([
            'status' => 'graded',
            'marks_awarded' => $marks,
            'penalty_percent' => $penalty,
            'final_marks' => $final,
            'percentage' => $assignment->max_marks > 0 ? round($final / $assignment->max_marks * 100, 2) : 0,
            'passed' => $assignment->pass_marks === null ? true : $final >= $assignment->pass_marks,
            'feedback' => $feedback,
            'graded_by' => $grader->id,
            'graded_at' => now(),
        ]);

        $this->progress->onAssignmentGraded($submission);
        $this->notifyStudent($submission);

        return $submission->fresh();
    }

    /** Send the work back with feedback; the student can resubmit even after the deadline. */
    public function returnForChanges(AssignmentSubmission $submission, User $grader, string $feedback): AssignmentSubmission
    {
        $submission->update([
            'status' => 'returned',
            'marks_awarded' => null,
            'penalty_percent' => 0,
            'final_marks' => null,
            'percentage' => null,
            'passed' => null,
            'feedback' => $feedback,
            'graded_by' => $grader->id,
            'graded_at' => null,
            'returned_at' => now(),
        ]);

        $this->progress->onAssignmentGraded($submission);
        $this->notifyStudent($submission);

        return $submission->fresh();
    }

    private function notifyStudent(AssignmentSubmission $submission): void
    {
        $submission = $submission->fresh()->load('user', 'assignment');
        $submission->user?->notify(new \App\Notifications\AssignmentGradedNotification($submission));
    }

    /** Per-assignment numbers for teachers. */
    public function stats(Assignment $assignment): array
    {
        $enrolled = $assignment->course->enrollments()->whereIn('status', ['active', 'completed'])->count();
        $subs = $assignment->submissions();
        $graded = (clone $subs)->where('status', 'graded');
        $gradedCount = (clone $graded)->count();

        return [
            'enrolled' => $enrolled,
            'submitted' => (clone $subs)->count(),
            'pending' => (clone $subs)->where('status', 'submitted')->count(),
            'returned' => (clone $subs)->where('status', 'returned')->count(),
            'graded' => $gradedCount,
            'late' => (clone $subs)->where('is_late', true)->count(),
            'missing' => max(0, $enrolled - (clone $subs)->count()),
            'average' => round((float) (clone $graded)->avg('percentage'), 1),
            'pass_rate' => $gradedCount ? round((clone $graded)->where('passed', true)->count() / $gradedCount * 100, 1) : 0,
        ];
    }

    private function storeFile(Assignment $assignment, User $student, UploadedFile $file): array
    {
        $original = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $base = Str::limit(Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'file', 60, '');
        $name = Str::random(8) . '_' . $base . '.' . $ext;

        $path = $file->storeAs("assignments/{$assignment->id}/submissions/{$student->id}", $name, Assignment::DISK);

        return ['path' => $path, 'name' => Str::limit($original, 180, ''), 'size' => (int) $file->getSize()];
    }
}
