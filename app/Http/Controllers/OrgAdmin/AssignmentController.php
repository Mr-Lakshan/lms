<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\User;
use App\Services\AssignmentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Assignment settings and grading for org admins and teachers (own courses only).
 */
class AssignmentController extends Controller
{
    public function __construct(private AssignmentService $assignments)
    {
    }

    /* ==================== SETTINGS ==================== */

    /** Settings page for an assignment lesson. Creates a draft assignment on first visit. */
    public function edit(Lesson $lesson)
    {
        $course = $this->authorizeLesson($lesson);

        abort_unless($lesson->isAssignment(), 404, 'This lesson is not an assignment.');

        $assignment = $lesson->assignment ?? Assignment::create([
            'course_id' => $course->id,
            'lesson_id' => $lesson->id,
            'created_by' => auth()->id(),
            'title' => $lesson->title,
            'max_file_kb' => min(10240, (int) config('lms.assignments.max_file_kb')),
        ]);

        return view('orgadmin.assignments.edit', [
            'lesson' => $lesson,
            'course' => $course,
            'assignment' => $assignment,
            'stats' => $this->assignments->stats($assignment->load('course')),
        ]);
    }

    public function update(Request $request, Lesson $lesson)
    {
        $course = $this->authorizeLesson($lesson);
        $assignment = $lesson->assignment;
        abort_unless($assignment, 404);

        $maxFileKb = (int) config('lms.assignments.max_file_kb');

        \App\Support\Regional::convertRequestInputs($request, ['due_at', 'late_until']);
        $data = $request->validate([
            'title' => 'required|string|min:3|max:255',
            'instructions' => 'nullable|string|max:20000',
            'rubric' => 'nullable|string|max:10000',
            'submission_type' => ['required', Rule::in(array_keys(Assignment::SUBMISSION_TYPES))],
            'allowed_extensions' => ['nullable', 'string', 'max:255', 'regex:/^[a-zA-Z0-9,.\s]*$/'],
            'max_file_mb' => 'nullable|numeric|min:0.1|max:' . round($maxFileKb / 1024, 1),
            'max_files' => 'nullable|integer|min:1|max:' . config('lms.assignments.max_files'),
            'max_marks' => 'required|integer|min:1|max:1000',
            'pass_marks' => 'nullable|integer|min:0|lte:max_marks',
            'due_at' => 'nullable|date',
            'allow_late' => 'nullable|boolean',
            'late_until' => 'nullable|date|after_or_equal:due_at',
            'late_penalty_percent' => 'nullable|integer|min:0|max:100',
            'allow_resubmission' => 'nullable|boolean',
            'is_published' => 'nullable|boolean',
            'resource' => 'nullable|file|max:' . config('lms.assignments.max_resource_kb'),
        ], [
            'allowed_extensions.regex' => 'List file types separated by commas, e.g. pdf, docx, zip.',
            'pass_marks.lte' => 'The pass mark cannot be higher than the maximum marks.',
            'late_until.after_or_equal' => '"Accept late work until" must be after the due date.',
            'max_file_mb.max' => 'The largest file allowed is ' . Assignment::formatKb($maxFileKb) . '.',
        ]);

        $allowLate = $request->boolean('allow_late');

        $attributes = [
            'title' => $data['title'],
            'instructions' => $data['instructions'] ?? null,
            'rubric' => $data['rubric'] ?? null,
            'submission_type' => $data['submission_type'],
            'allowed_extensions' => $this->cleanExtensions($data['allowed_extensions'] ?? null),
            'max_file_kb' => isset($data['max_file_mb']) ? (int) round($data['max_file_mb'] * 1024) : $assignment->max_file_kb,
            'max_files' => (int) ($data['max_files'] ?? 1),
            'max_marks' => (int) $data['max_marks'],
            'pass_marks' => isset($data['pass_marks']) && $data['pass_marks'] !== '' ? (int) $data['pass_marks'] : null,
            'due_at' => $data['due_at'] ?? null,
            'allow_late' => $allowLate,
            'late_until' => $allowLate && ! empty($data['due_at']) ? ($data['late_until'] ?? null) : null,
            'late_penalty_percent' => $allowLate ? (int) ($data['late_penalty_percent'] ?? 0) : 0,
            'allow_resubmission' => $request->boolean('allow_resubmission'),
            'is_published' => $request->boolean('is_published'),
        ];

        if ($request->hasFile('resource')) {
            $file = $request->file('resource');
            $assignment->deleteResource();
            $name = Str::random(8) . '_' . (Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'resource') . '.' . strtolower($file->getClientOriginalExtension() ?: 'bin');
            $attributes += [
                'resource_path' => $file->storeAs("assignments/{$assignment->id}/resource", $name, Assignment::DISK),
                'resource_name' => Str::limit($file->getClientOriginalName(), 180, ''),
                'resource_size' => $file->getSize(),
            ];
        }

        $assignment->update($attributes);

        // Keep the lesson title in step with the assignment title.
        if ($lesson->title !== $assignment->title) {
            $lesson->update(['title' => $assignment->title]);
        }

        // Publishing/unpublishing changes what counts towards course progress.
        if ($assignment->wasChanged('is_published')) {
            app(\App\Services\ProgressService::class)->recalculateCourse($course);
        }

        return redirect()->route('admin.lessons.assignment', $lesson)->with('success', 'Assignment saved.');
    }

    public function destroyResource(Lesson $lesson)
    {
        $this->authorizeLesson($lesson);
        $assignment = $lesson->assignment;
        abort_unless($assignment, 404);

        $assignment->deleteResource();
        $assignment->update(['resource_path' => null, 'resource_name' => null, 'resource_size' => null]);

        return back()->with('success', 'Resource file removed.');
    }

    /* ==================== GRADING ==================== */

    public function index(Request $request)
    {
        $status = $request->input('status', 'submitted');
        $courseIds = $this->scopedCourses()->pluck('id');

        $selected = $request->filled('assignment')
            ? Assignment::whereIn('course_id', $courseIds)->with('course', 'lesson')->find($request->integer('assignment'))
            : null;

        $submissions = AssignmentSubmission::query()
            ->whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->with(['user', 'assignment.course'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($selected, fn ($q) => $q->where('assignment_id', $selected->id))
            ->when($request->filled('course'), fn ($q) => $q->whereHas('assignment', fn ($a) => $a->where('course_id', $request->integer('course'))))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . $request->q . '%';
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->orderBy('submitted_at', $status === 'submitted' ? 'asc' : 'desc')
            ->paginate(20)
            ->withQueryString();

        $base = AssignmentSubmission::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))
            ->when($selected, fn ($q) => $q->where('assignment_id', $selected->id));
        $counts = [
            'submitted' => (clone $base)->where('status', 'submitted')->count(),
            'returned' => (clone $base)->where('status', 'returned')->count(),
            'graded' => (clone $base)->where('status', 'graded')->count(),
        ];
        $counts['all'] = array_sum($counts);

        // For one assignment: who hasn't submitted yet.
        $missing = collect();
        if ($selected) {
            $missing = User::whereIn('id', $selected->course->enrollments()->whereIn('status', ['active', 'completed'])->pluck('user_id'))
                ->whereNotIn('id', $selected->submissions()->pluck('user_id'))
                ->orderBy('name')
                ->get(['id', 'name', 'email']);
        }

        return view('orgadmin.assignments.index', [
            'submissions' => $submissions,
            'counts' => $counts,
            'status' => $status,
            'courses' => $this->scopedCourses()->orderBy('title')->get(['id', 'title']),
            'assignmentList' => Assignment::whereIn('course_id', $courseIds)->with('course:id,title')
                ->withCount(['submissions as pending_count' => fn ($q) => $q->where('status', 'submitted')])
                ->orderBy('due_at')->get(),
            'selected' => $selected,
            'stats' => $selected ? $this->assignments->stats($selected) : null,
            'missing' => $missing,
            'assignmentPending' => AssignmentSubmission::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courseIds))->where('status', 'submitted')->count(),
            'quizPending' => \App\Models\QuizAttempt::whereHas('quiz', fn ($q) => $q->whereIn('course_id', $courseIds))->pendingReview()->count(),
        ]);
    }

    public function show(AssignmentSubmission $submission)
    {
        $this->authorizeSubmission($submission);
        $submission->load(['user', 'assignment.course', 'assignment.lesson.chapter', 'grader']);

        $assignment = $submission->assignment;
        $siblings = $assignment->submissions()->where('status', 'submitted')->orderBy('submitted_at')->pluck('id');
        $position = $siblings->search($submission->id);
        $nextId = $siblings->first(fn ($id) => $id !== $submission->id && ($position === false || $siblings->search($id) > $position))
            ?? $siblings->first(fn ($id) => $id !== $submission->id);

        // Plagiarism check inside the LMS: compared with the other students' typed answers.
        $similarity = \App\Ai\SimilarityChecker::bestMatch($submission->text_answer,
            $assignment->submissions()->whereKeyNot($submission->id)->where('user_id', '!=', $submission->user_id)
                ->whereNotNull('text_answer')->with('user:id,name')->latest('id')->limit(300)->get()
                ->map(fn ($o) => ['text' => $o->text_answer, 'label' => $o->user?->name ?? 'another student', 'url' => route('admin.assignments.submissions.show', $o)]));

        return view('orgadmin.assignments.show', [
            'submission' => $submission,
            'assignment' => $assignment,
            'nextId' => $nextId,
            'similarity' => $similarity,
            'aiGrading' => app(\App\Ai\AiService::class)->enabled(auth()->user()->organization, 'grading'),
        ]);
    }

    public function grade(Request $request, AssignmentSubmission $submission)
    {
        $this->authorizeSubmission($submission);
        $max = $submission->assignment->max_marks;

        $data = $request->validate([
            'action' => 'required|in:grade,return',
            'marks' => 'nullable|required_if:action,grade|numeric|min:0|max:' . $max,
            'feedback' => 'nullable|required_if:action,return|string|max:10000',
            'waive_penalty' => 'nullable|boolean',
        ], [
            'marks.required_if' => 'Enter the marks for this submission.',
            'marks.max' => "Marks cannot be more than {$max}.",
            'feedback.required_if' => 'Tell the student what to change before returning the work.',
        ]);

        if ($data['action'] === 'return') {
            $this->assignments->returnForChanges($submission, $request->user(), $data['feedback']);
            $message = 'Returned to the student for changes.';
        } else {
            $this->assignments->grade($submission, $request->user(), (float) $data['marks'], $data['feedback'] ?? null, $request->boolean('waive_penalty'));
            $message = 'Grade saved.';
        }
        \App\Support\ActivityLog::record('grading.assignment', $submission, ($data['action'] === 'return' ? 'Returned ' : 'Graded ') . ($submission->user?->name ?? 'a student')
            . "'s \"{$submission->assignment->title}\"" . ($data['action'] === 'return' ? ' for changes' : ': ' . (float) $submission->fresh()->final_marks . ' / ' . $submission->assignment->max_marks));

        if ($request->boolean('next') && ($nextId = $submission->assignment->submissions()->where('status', 'submitted')->orderBy('submitted_at')->value('id'))) {
            return redirect()->route('admin.assignments.submissions.show', $nextId)->with('success', $message . ' Here is the next one.');
        }

        return redirect()->route('admin.assignments.submissions.show', $submission)->with('success', $message);
    }

    /* ==================== HELPERS ==================== */

    private function authorizeLesson(Lesson $lesson): Course
    {
        $lesson->loadMissing('chapter.course');
        $course = $lesson->chapter?->course;
        abort_unless($course && $course->isManageableBy(auth()->user()), 403, 'Unauthorized action.');

        return $course;
    }

    private function authorizeSubmission(AssignmentSubmission $submission): void
    {
        abort_unless($submission->assignment?->course?->isManageableBy(auth()->user()), 403, 'Unauthorized action.');
    }

    private function scopedCourses(): Builder
    {
        return Course::manageableBy(auth()->user());
    }

    private function cleanExtensions(?string $list): ?string
    {
        $clean = collect(explode(',', (string) $list))
            ->map(fn ($e) => strtolower(trim($e, " .\t\n")))
            ->filter()
            ->reject(fn ($e) => in_array($e, ['php', 'phtml', 'phar', 'exe', 'sh', 'bat', 'js', 'html', 'htm', 'svg'], true))
            ->unique()
            ->implode(',');

        return $clean !== '' ? $clean : null;
    }
}
