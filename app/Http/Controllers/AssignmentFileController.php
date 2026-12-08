<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Services\ProgressService;
use Illuminate\Support\Facades\Storage;

/**
 * Assignment files live on the private disk and are only served through here.
 */
class AssignmentFileController extends Controller
{
    public function __construct(private ProgressService $progress)
    {
    }

    /** The teacher's resource file: course staff, or students who can open the lesson. */
    public function resource(Assignment $assignment)
    {
        $user = auth()->user();
        $assignment->loadMissing('course', 'lesson.chapter.course');

        $allowed = $assignment->course?->isManageableBy($user)
            || ($assignment->is_published && $assignment->lesson && $this->progress->canAccessLesson($user, $assignment->lesson));
        abort_unless($allowed && $assignment->resource_path, 404);

        $disk = Storage::disk(Assignment::DISK);
        abort_unless($disk->exists($assignment->resource_path), 404);

        return $disk->download($assignment->resource_path, $assignment->resource_name ?: basename($assignment->resource_path));
    }

    /** A file a student uploaded: that student, or staff who manage the course. */
    public function submission(AssignmentSubmission $submission, int $index)
    {
        $user = auth()->user();
        $submission->loadMissing('assignment.course');

        $allowed = $submission->user_id === $user->id || $submission->assignment?->course?->isManageableBy($user);
        abort_unless($allowed, 404);

        $file = $submission->fileList()[$index] ?? null;
        $disk = Storage::disk(Assignment::DISK);
        abort_unless($file && $file['path'] && $disk->exists($file['path']), 404);

        return $disk->download($file['path'], $file['name']);
    }
}
