<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Ai\AiException;
use App\Ai\AiGrader;
use App\Http\Controllers\Controller;
use App\Models\AssignmentSubmission;
use App\Models\QuestionResponse;
use App\Models\QuizAttempt;

/** "Suggest a grade with AI" buttons on the grading pages (org admins and teachers). */
class AiGradingController extends Controller
{
    private const MAX_PER_ATTEMPT = 10;

    public function response(QuestionResponse $response, AiGrader $grader)
    {
        $response->load('quizAttempt.quiz', 'question');
        $this->authorizeAttempt($response->quizAttempt);
        abort_unless($response->question?->needsManualGrading(), 404);

        $back = redirect()->to(route('admin.grading.show', $response->quizAttempt) . '#response-' . $response->id);
        try {
            $review = $grader->suggestForResponse($response, auth()->user());
        } catch (AiException $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with('success', "AI suggests {$review['score']} / {$review['max']}. Check it, then use or change it.");
    }

    /** Suggestions for every written answer of an attempt that doesn't have one yet. */
    public function attempt(QuizAttempt $attempt, AiGrader $grader)
    {
        $this->authorizeAttempt($attempt);
        $back = redirect()->route('admin.grading.show', $attempt);

        $responses = $attempt->responses()->with('question')->get()
            ->filter(fn ($r) => $r->question?->needsManualGrading() && empty($r->ai_review) && trim((string) $r->answer) !== '')
            ->take(self::MAX_PER_ATTEMPT);
        if ($responses->isEmpty()) {
            return $back->with('success', 'Every written answer already has an AI suggestion (or is empty).');
        }

        $done = 0;
        foreach ($responses as $response) {
            try {
                $grader->suggestForResponse($response, auth()->user());
                $done++;
            } catch (AiException $e) {
                return $back->with($done ? 'success' : 'error', ($done ? "AI suggested grades for {$done} " . str('answer')->plural($done) . ', then stopped: ' : '') . $e->getMessage());
            }
        }

        return $back->with('success', "AI suggested grades for {$done} " . str('answer')->plural($done) . '. Review each one before saving.');
    }

    public function submission(AssignmentSubmission $submission, AiGrader $grader)
    {
        abort_unless($submission->assignment?->course?->isManageableBy(auth()->user()), 403);

        $back = redirect()->route('admin.assignments.submissions.show', $submission);
        try {
            $review = $grader->suggestForSubmission($submission, auth()->user());
        } catch (AiException $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with('success', "AI suggests {$review['score']} / {$review['max']}. Check it, then use or change it.");
    }

    private function authorizeAttempt(?QuizAttempt $attempt): void
    {
        abort_unless($attempt && ! $attempt->isInProgress(), 404);
        abort_unless($attempt->quiz?->resolveCourse()?->isManageableBy(auth()->user()), 403, 'You cannot grade this attempt.');
    }
}
