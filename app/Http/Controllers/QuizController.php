<?php

namespace App\Http\Controllers;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use Illuminate\Http\Request;

class QuizController extends Controller
{
    /**
     * Show the result of a quiz attempt.
     */
    public function result(QuizAttempt $attempt)
    {
        $attempt->load([
            'quiz.course',
            'quiz.lesson.chapter.course',
            'responses.question',
            'user',
            'grader',
        ]);

        // An unfinished attempt has no result yet: send the student back to it.
        if ($attempt->isInProgress() && $attempt->user_id === auth()->id()) {
            return redirect()->route('quizzes.take', ['quizId' => $attempt->quiz_id]);
        }

        $user = auth()->user();
        $orgId = $attempt->quiz->organizationId();

        // The owner can always view; org admins/teachers/super admins of the same org can review.
        $isOwner = $attempt->user_id === $user->id;
        $isOrgStaff = $user->isSuperAdmin()
            || (($user->isOrgAdmin() || $user->isTeacher()) && $orgId && $user->organization_id === $orgId);

        abort_unless($isOwner || $isOrgStaff, 403);

        return view('quiz.result', [
            'attempt' => $attempt,
            'quiz' => $attempt->quiz,
        ]);
    }

    /**
     * The signed-in user's own quiz attempt history.
     */
    public function history(Request $request)
    {
        $user = auth()->user();

        $attempts = QuizAttempt::where('user_id', $user->id)
            ->with(['quiz.course', 'quiz.lesson'])
            ->when($request->filled('quiz'), fn ($q) => $q->where('quiz_id', $request->integer('quiz')))
            ->latest('started_at')
            ->paginate(20)
            ->withQueryString();

        $quizFilter = $request->filled('quiz') ? Quiz::find($request->integer('quiz')) : null;

        $summary = [
            'total' => QuizAttempt::where('user_id', $user->id)->submitted()->count(),
            'passed' => QuizAttempt::where('user_id', $user->id)->where('status', 'graded')->where('passed', true)->count(),
            'pending' => QuizAttempt::where('user_id', $user->id)->pendingReview()->count(),
            'average' => round((float) QuizAttempt::where('user_id', $user->id)->where('status', 'graded')->avg('percentage'), 1),
        ];

        $layout = match ($user->role) {
            'org_admin' => 'layouts.orgadmin',
            'teacher' => 'layouts.teacher',
            'super_admin' => 'layouts.superadmin',
            default => 'layouts.student',
        };

        return view('quiz.history', compact('attempts', 'summary', 'quizFilter', 'layout'));
    }
}
