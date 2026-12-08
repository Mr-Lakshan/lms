<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Services\AssignmentService;
use App\Services\ProgressService;
use Illuminate\Http\Request;

class AssignmentController extends Controller
{
    public function __construct(private AssignmentService $assignments, private ProgressService $progress)
    {
    }

    /** All assignments in the student's courses, by what needs doing. */
    public function index(Request $request)
    {
        $user = $request->user();
        $courseIds = Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])->pluck('course_id');

        $assignments = Assignment::visible()
            ->whereIn('course_id', $courseIds)
            ->with(['course:id,title,slug', 'lesson:id,chapter_id,title', 'submissions' => fn ($q) => $q->where('user_id', $user->id)])
            ->get()
            ->map(function (Assignment $a) {
                $a->mySubmission = $a->submissions->first();
                return $a;
            });

        $todo = $assignments->filter(fn ($a) => ! $a->mySubmission || $a->mySubmission->isReturned())
            ->sortBy(fn ($a) => [$a->isClosed() && ! $a->mySubmission?->isReturned() ? 1 : 0, $a->due_at?->timestamp ?? PHP_INT_MAX]);
        $submitted = $assignments->filter(fn ($a) => $a->mySubmission?->isSubmitted())->sortByDesc(fn ($a) => $a->mySubmission->submitted_at);
        $graded = $assignments->filter(fn ($a) => $a->mySubmission?->isGraded())->sortByDesc(fn ($a) => $a->mySubmission->graded_at);

        return view('student.assignments.index', compact('todo', 'submitted', 'graded'));
    }

    public function submit(Request $request, Course $course, Lesson $lesson)
    {
        $user = $request->user();
        $lesson->loadMissing('chapter', 'assignment');
        abort_unless($lesson->chapter && $lesson->chapter->course_id === $course->id, 404);

        $assignment = $lesson->assignment;
        abort_unless($assignment && $assignment->is_published && $lesson->isAssignment(), 404);

        $enrollment = $this->progress->enrollmentFor($user, $course);
        if (! $enrollment || ! $enrollment->grantsAccess() || ! $this->progress->canAccessLesson($user, $lesson)) {
            return redirect()->route('student.courses.show', $course)->with('error', 'Enroll in the course to submit this assignment.');
        }

        $rules = [
            'text_answer' => 'nullable|string|max:50000',
            'link_url' => 'nullable|url|max:2048',
            'files' => 'nullable|array|max:' . $assignment->max_files,
            'files.*' => 'file|max:' . $assignment->max_file_kb . '|extensions:' . implode(',', $assignment->extensions()),
            'remove_files' => 'nullable|array',
            'remove_files.*' => 'integer|min:0',
        ];

        $request->validate($rules, [
            'files.*.max' => 'Each file can be up to ' . Assignment::formatKb($assignment->max_file_kb) . '.',
            'files.*.extensions' => 'Allowed file types: ' . implode(', ', $assignment->extensions()) . '.',
            'files.max' => "You can attach up to {$assignment->max_files} files.",
            'link_url.url' => 'Please enter a full link, starting with https://',
        ]);

        $before = $assignment->submissionFor($user);

        $submission = $this->assignments->submit($assignment->setRelation('course', $course), $user, [
            'text_answer' => $request->input('text_answer'),
            'link_url' => $request->input('link_url'),
            'files' => $request->file('files', []),
            'remove_files' => $request->input('remove_files', []),
        ]);

        $message = $before ? 'Your work has been resubmitted.' : 'Your assignment has been submitted.';
        if ($submission->is_late) {
            $message .= ' It was marked as late' . ($assignment->late_penalty_percent ? " ({$assignment->late_penalty_percent}% late penalty may apply)." : '.');
        }

        return redirect()->route('student.courses.lesson', [$course, $lesson])->with('success', $message);
    }
}
