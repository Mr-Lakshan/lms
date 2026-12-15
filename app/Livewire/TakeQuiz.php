<?php

namespace App\Livewire;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuestionResponse;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.quiz')]
class TakeQuiz extends Component
{
    public Quiz $quiz;
    public QuizAttempt $attempt;

    /** Ordered list of question ids for this attempt (server-controlled). */
    #[\Livewire\Attributes\Locked]
    public array $questionOrder = [];

    /** answers[questionId] => string | array */
    public array $answers = [];

    public int $currentIndex = 0;
    #[\Livewire\Attributes\Locked]
    public bool $finished = false;

    public function mount(int $quizId)
    {
        $quiz = Quiz::with(['questions', 'course', 'lesson.chapter.course'])->findOrFail($quizId);

        // Scope: taker must belong to the same organization as the quiz's course.
        $user = auth()->user();
        $orgId = $quiz->organizationId();
        abort_unless($user->isSuperAdmin() || ($orgId && $user->organization_id === $orgId), 403);

        abort_unless($quiz->is_published, 404, 'This quiz is not available.');

        // Students must be enrolled in the course (or the quiz must be in a free preview lesson).
        if (! app(\App\Services\ProgressService::class)->canAccessQuiz($user, $quiz)) {
            $course = $quiz->resolveCourse();
            session()->flash('error', 'Please enroll in this course to take the quiz.');

            return $this->redirect($course && $user->isStudent()
                ? route('student.courses.show', $course)
                : route('dashboard'));
        }

        if ($quiz->questions->isEmpty()) {
            abort(404, 'This quiz has no questions yet.');
        }

        $this->quiz = $quiz;

        $userId = auth()->id();

        // Resume an in-progress attempt, or start a new one.
        $attempt = $quiz->attempts()
            ->where('user_id', $userId)
            ->where('status', 'in_progress')
            ->latest()
            ->first();

        if (! $attempt) {
            if (! $quiz->canUserAttempt($userId)) {
                // No attempts left — bounce to the latest result.
                $last = $quiz->attempts()
                    ->where('user_id', $userId)
                    ->latest()
                    ->first();

                if ($last) {
                    $this->redirectRoute('quizzes.result', ['attempt' => $last->id]);
                    return;
                }

                abort(403, 'You have no attempts remaining for this quiz.');
            }

            $priorCount = $quiz->attempts()
                ->where('user_id', $userId)
                ->whereIn('status', ['completed', 'graded'])
                ->count();

            $attempt = $quiz->attempts()->create([
                'user_id' => $userId,
                'attempt_number' => $priorCount + 1,
                'started_at' => now(),
                'status' => 'in_progress',
                'answers' => [],
            ]);
        }

        $this->attempt = $attempt;

        // Question order is fixed per attempt: drawn once (random pool / shuffle) and stored.
        $existingIds = $quiz->questions->pluck('id')->all();
        $stored = array_values(array_intersect((array) $attempt->question_ids, $existingIds));

        if (empty($stored)) {
            $stored = $quiz->drawQuestionIds($attempt->id);
            $attempt->update(['question_ids' => $stored]);
        }

        $this->questionOrder = $stored;

        // Restore any saved draft answers.
        $this->answers = $attempt->answers ?? [];

        // Auto-submit if the time limit already elapsed on resume.
        $remaining = $this->secondsRemaining();
        if ($remaining !== null && $remaining <= 0) {
            $this->submitQuiz();
        }
    }

    /**
     * Seconds left, or null when the quiz has no time limit.
     */
    #[Computed]
    public function secondsRemaining(): ?int
    {
        if (! $this->quiz->time_limit) {
            return null;
        }

        $deadline = Carbon::parse($this->attempt->started_at)->addMinutes($this->quiz->time_limit);
        return max(0, $deadline->getTimestamp() - now()->getTimestamp());
    }

    #[Computed]
    public function questions()
    {
        $byId = $this->quiz->questions->keyBy('id');
        return collect($this->questionOrder)->map(fn ($id) => $byId->get($id))->filter()->values();
    }

    /**
     * Display order of a question's options (indexes). Values stay the original
     * index, so grading is unaffected; the shuffle is stable for the attempt.
     */
    public function optionOrder($question): array
    {
        $indexes = array_keys((array) $question->options);

        if ($this->quiz->randomize_options && $question->isMultipleChoice()) {
            mt_srand(crc32($this->attempt->id . '-' . $question->id));
            shuffle($indexes);
            mt_srand();
        }

        return $indexes;
    }

    #[Computed]
    public function answeredCount(): int
    {
        return collect($this->answers)
            ->filter(fn ($v) => is_array($v) ? count($v) > 0 : trim((string) $v) !== '')
            ->count();
    }

    public function goTo(int $index)
    {
        $max = count($this->questionOrder) - 1;
        $this->currentIndex = max(0, min($index, $max));
        $this->persistDraft();
    }

    public function next()
    {
        $this->goTo($this->currentIndex + 1);
    }

    public function previous()
    {
        $this->goTo($this->currentIndex - 1);
    }

    /**
     * Auto-save the draft answers onto the attempt.
     */
    public function persistDraft()
    {
        if ($this->attempt->status === 'in_progress') {
            $this->attempt->update(['answers' => $this->answers]);
        }
    }

    public function updatedAnswers()
    {
        $this->persistDraft();
    }

    public function submitQuiz()
    {
        if ($this->attempt->status !== 'in_progress') {
            $this->redirectRoute('quizzes.result', ['attempt' => $this->attempt->id]);
            return;
        }

        // Clear any previous responses (defensive, in case of resubmit).
        $this->attempt->responses()->delete();

        foreach ($this->questions as $question) {
            $value = $this->answers[$question->id] ?? null;

            $payload = [
                'quiz_attempt_id' => $this->attempt->id,
                'question_id' => $question->id,
                'answer' => null,
                'selected_options' => null,
                'is_correct' => null,
                'points_earned' => 0,
            ];

            if ($question->allowsMultipleAnswers()) {
                $payload['selected_options'] = is_array($value) ? array_values($value) : [];
            } else {
                $payload['answer'] = is_array($value) ? ($value[0] ?? null) : $value;
            }

            $response = QuestionResponse::create($payload);

            // Auto-grade objective questions; short answers stay ungraded (null).
            $response->autoGrade();
        }

        // Mark completed, then compute score (sets status => graded).
        $this->attempt->update([
            'completed_at' => now(),
            'status' => 'completed',
        ]);

        $this->attempt->refresh()->load('responses.question');
        $this->attempt->calculateScore();

        // Answers waiting for manual grading → tell the course teacher.
        if ($this->attempt->fresh()->status === 'completed') {
            $teacher = $this->attempt->quiz?->course?->teacher;
            if ($teacher && $teacher->is_active && $teacher->id !== auth()->id()) {
                $teacher->notify(new \App\Notifications\QuizNeedsGradingNotification($this->attempt->load('user', 'quiz')));
            }
        }

        $this->redirectRoute('quizzes.result', ['attempt' => $this->attempt->id]);
    }

    public function render()
    {
        return view('livewire.take-quiz');
    }
}
