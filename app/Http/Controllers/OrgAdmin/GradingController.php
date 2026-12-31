<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Manual grading + attempt history for org admins and teachers.
 * Teachers only see attempts for courses they teach.
 */
class GradingController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'completed'); // completed = awaiting review

        $attempts = $this->scopedAttempts()
            ->with(['user', 'quiz.course', 'quiz.lesson'])
            ->when($status === 'all', fn ($q) => $q->submitted(), fn ($q) => $q->where('status', $status))
            ->when($request->filled('quiz'), fn ($q) => $q->where('quiz_id', $request->integer('quiz')))
            ->when($request->filled('course'), fn ($q) => $q->whereHas('quiz', fn ($w) => $w->where('course_id', $request->integer('course'))))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . $request->q . '%';
                $q->whereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->orderBy($status === 'completed' ? 'completed_at' : 'updated_at', $status === 'completed' ? 'asc' : 'desc')
            ->paginate(20)
            ->withQueryString();

        // One grouped query for the three tab counts.
        $byStatus = $this->scopedAttempts()->whereIn('status', ['completed', 'graded', 'in_progress'])
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $counts = [
            'completed' => (int) ($byStatus['completed'] ?? 0), // = pendingReview()
            'graded' => (int) ($byStatus['graded'] ?? 0),
            'in_progress' => (int) ($byStatus['in_progress'] ?? 0),
        ];

        $courses = $this->scopedCourses()->orderBy('title')->get(['id', 'title']);
        $selectedQuiz = $request->filled('quiz')
            ? Quiz::whereIn('course_id', $courses->pluck('id'))->find($request->integer('quiz'))
            : null;

        // Per-quiz analytics when a single quiz is selected.
        $quizStats = null;
        if ($selectedQuiz) {
            $graded = QuizAttempt::where('quiz_id', $selectedQuiz->id)->where('status', 'graded');
            $gradedCount = (clone $graded)->count();
            $quizStats = [
                'attempts' => QuizAttempt::where('quiz_id', $selectedQuiz->id)->submitted()->count(),
                'students' => QuizAttempt::where('quiz_id', $selectedQuiz->id)->submitted()->distinct('user_id')->count('user_id'),
                'average' => round((float) (clone $graded)->avg('percentage'), 1),
                'pass_rate' => $gradedCount ? round((clone $graded)->where('passed', true)->count() / $gradedCount * 100, 1) : 0,
            ];
        }

        return view('orgadmin.grading.index', [
            'attempts' => $attempts,
            'counts' => $counts,
            'status' => $status,
            'courses' => $courses,
            'selectedQuiz' => $selectedQuiz,
            'quizStats' => $quizStats,
            'assignmentPending' => \App\Models\AssignmentSubmission::whereHas('assignment', fn ($q) => $q->whereIn('course_id', $courses->pluck('id')))->where('status', 'submitted')->count(),
            'layout' => $this->layout(),
        ]);
    }

    public function show(QuizAttempt $attempt)
    {
        $this->authorizeAttempt($attempt);

        abort_if($attempt->isInProgress(), 404, 'This attempt has not been submitted yet.');

        $attempt->load(['user', 'quiz.course', 'quiz.lesson', 'responses.question', 'responses.grader', 'grader']);

        $order = array_flip((array) ($attempt->question_ids ?? []));
        $responses = $attempt->responses->sortBy(fn ($r) => $order[$r->question_id] ?? PHP_INT_MAX)->values();

        $previousAttempts = QuizAttempt::where('quiz_id', $attempt->quiz_id)
            ->where('user_id', $attempt->user_id)
            ->where('id', '!=', $attempt->id)
            ->submitted()
            ->latest('completed_at')
            ->get(['id', 'attempt_number', 'percentage', 'passed', 'status', 'completed_at']);

        // Plagiarism check inside the LMS: written answers compared with other students' answers to the same question.
        $similarity = [];
        foreach ($responses as $response) {
            if (! $response->question->needsManualGrading() || ! \App\Ai\SimilarityChecker::checkable($response->answer)) {
                continue;
            }
            $others = \App\Models\QuestionResponse::where('question_id', $response->question_id)
                ->whereKeyNot($response->id)
                ->whereHas('quizAttempt', fn ($q) => $q->where('user_id', '!=', $attempt->user_id))
                ->whereNotNull('answer')->with('quizAttempt.user:id,name')->latest('id')->limit(300)->get()
                ->map(fn ($r) => ['text' => $r->answer, 'label' => $r->quizAttempt?->user?->name ?? 'another student', 'url' => route('admin.grading.show', $r->quiz_attempt_id) . '#response-' . $r->id]);
            $similarity[$response->id] = \App\Ai\SimilarityChecker::bestMatch($response->answer, $others);
        }

        return view('orgadmin.grading.show', [
            'attempt' => $attempt,
            'responses' => $responses,
            'previousAttempts' => $previousAttempts,
            'layout' => $this->layout(),
            'similarity' => $similarity,
            'aiGrading' => app(\App\Ai\AiService::class)->enabled($attempt->user?->organization ?? auth()->user()->organization, 'grading'),
        ]);
    }

    public function update(Request $request, QuizAttempt $attempt)
    {
        $this->authorizeAttempt($attempt);
        abort_if($attempt->isInProgress(), 422, 'This attempt has not been submitted yet.');

        $attempt->load('responses.question', 'quiz');

        $validated = $request->validate([
            'grades' => 'array',
            'grades.*.points' => 'nullable|integer|min:0',
            'grades.*.feedback' => 'nullable|string|max:5000',
            'attempt_feedback' => 'nullable|string|max:5000',
        ]);

        $grades = $validated['grades'] ?? [];
        $errors = [];

        foreach ($attempt->responses as $response) {
            $input = $grades[$response->id] ?? null;
            if ($input === null) {
                continue;
            }

            $points = $input['points'] ?? null;
            $feedback = $input['feedback'] ?? null;
            $max = (int) $response->question->points;

            // Manual questions: points are required to count as graded.
            if ($points === null || $points === '') {
                if ($response->question->needsManualGrading() && $feedback !== null && trim($feedback) !== '') {
                    $response->update(['feedback' => trim($feedback)]);
                }
                continue;
            }

            if ((int) $points > $max) {
                $errors["grades.{$response->id}.points"] = "Question \"" . str($response->question->question_text)->limit(40) . "\" is worth at most {$max} points.";
                continue;
            }

            $changed = (int) $points !== (int) $response->points_earned
                || is_null($response->graded_at)
                || trim((string) $feedback) !== trim((string) $response->feedback);

            if ($changed) {
                $response->grade((int) $points, $feedback, auth()->user());
            }
        }

        if ($errors) {
            return back()->withErrors($errors)->withInput();
        }

        $attempt->feedback = isset($validated['attempt_feedback']) && trim($validated['attempt_feedback']) !== ''
            ? trim($validated['attempt_feedback'])
            : null;
        $attempt->save();

        $attempt->unsetRelation('responses');
        $attempt->calculateScore();

        // Fully graded now → tell the student.
        $attempt->refresh();
        if ($attempt->status === 'graded' && $attempt->user) {
            $attempt->user->notify(new \App\Notifications\QuizGradedNotification($attempt->load('quiz')));
        }

        if ($attempt->isGraded()) {
            $attempt->update(['graded_by' => auth()->id(), 'graded_at' => now()]);
        }

        \App\Support\ActivityLog::record('grading.quiz', $attempt, 'Graded ' . ($attempt->user?->name ?? 'a student') . "'s answers in \"" . ($attempt->quiz?->title ?? 'quiz') . '"'
            . ($attempt->isGraded() ? " ({$attempt->percentage}%)" : ''), ['course_id' => $attempt->quiz?->resolveCourse()?->id]);

        $message = $attempt->isGraded()
            ? "Attempt graded: {$attempt->percentage}% (" . ($attempt->passed ? 'passed' : 'not passed') . ').'
            : 'Grades saved. ' . $attempt->pendingResponsesCount() . ' answer(s) still need points.';

        if ($request->boolean('next') && $attempt->isGraded()) {
            $next = $this->scopedAttempts()->pendingReview()->oldest('completed_at')->first();
            if ($next) {
                return redirect()->route('admin.grading.show', $next)->with('success', $message);
            }

            return redirect()->route('admin.grading.index')->with('success', $message . ' Nothing else to grade.');
        }

        return redirect()->route('admin.grading.show', $attempt)->with('success', $message);
    }

    /* ==================== HELPERS ==================== */

    private function scopedCourses(): Builder
    {
        $user = auth()->user();

        return Course::manageableBy($user);
    }

    private ?\Illuminate\Support\Collection $scopedCourseIds = null;

    private function scopedAttempts(): Builder
    {
        $courseIds = $this->scopedCourseIds ??= $this->scopedCourses()->pluck('id');

        return QuizAttempt::whereHas('quiz', fn ($q) => $q->whereIn('course_id', $courseIds));
    }

    private function authorizeAttempt(QuizAttempt $attempt): void
    {
        $courseId = $attempt->quiz?->resolveCourse()?->id;

        abort_unless($courseId && $this->scopedCourses()->whereKey($courseId)->exists(), 403, 'You cannot grade this attempt.');
    }

    private function layout(): string
    {
        return auth()->user()->isTeacher() ? 'layouts.teacher' : 'layouts.orgadmin';
    }
}
