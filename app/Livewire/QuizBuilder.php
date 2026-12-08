<?php

namespace App\Livewire;

use App\Models\Lesson;
use App\Models\Question;
use App\Models\Quiz;
use App\Services\MediaService;
use App\Services\QuestionImporter;
use Livewire\Component;
use Livewire\WithFileUploads;

class QuizBuilder extends Component
{
    use WithFileUploads;

    /** Set when the quiz belongs to a lesson. */
    #[\Livewire\Attributes\Locked]
    public $lessonId;
    public $lesson;

    /** Set when editing a course-level quiz (or after a lesson quiz exists). */
    #[\Livewire\Attributes\Locked]
    public $quizId;
    public $quiz;

    // Quiz Settings
    public $showQuizSettings = false;
    public $quizTitle = '';
    public $quizDescription = '';
    public $quizInstructions = '';
    public $timeLimit = '';
    public $passingScore = 60;
    public $maxAttempts = '';
    public $questionPoolSize = '';
    public $showCorrectAnswers = true;
    public $randomizeQuestions = false;
    public $randomizeOptions = false;

    // Question Management
    public $showAddQuestion = false;
    public $editingQuestionId = null;
    public $questionType = 'multiple_choice';
    public $questionText = '';
    public $questionExplanation = '';
    public $questionImage;
    public $existingQuestionImage;
    public $questionPoints = 1;
    public $questionCategory = '';
    public $questionDifficulty = 'medium';

    // MCQ Options
    public $options = ['', '', '', ''];
    public $correctAnswers = [];

    // True/False
    public $trueFalseAnswer = 'true';

    // Short Answer / Essay
    public $sampleAnswer = '';

    // Question bank filters
    public $filterType = '';
    public $filterCategory = '';
    public $filterDifficulty = '';

    // Import
    public $showImport = false;
    public $importFile;
    public $importErrors = [];

    public function mount($lessonId = null, $quizId = null)
    {
        $orgId = auth()->user()->organization_id;

        if ($quizId) {
            $this->quiz = Quiz::with(['questions', 'course', 'lesson.chapter.course'])->findOrFail($quizId);
            abort_unless($this->quiz->resolveCourse()?->isManageableBy(auth()->user()), 403, 'Unauthorized action.');
            $this->quizId = $this->quiz->id;
            $this->lessonId = $this->quiz->lesson_id;
            $this->lesson = $this->quiz->lesson;
        } else {
            $this->lesson = Lesson::with(['quiz.questions', 'chapter.course'])->findOrFail($lessonId);
            abort_unless($this->lesson->chapter->course->isManageableBy(auth()->user()), 403, 'Unauthorized action.');
            $this->lessonId = $this->lesson->id;
            $this->quiz = $this->lesson->quiz;
            $this->quizId = $this->quiz?->id;
        }

        if ($this->quiz) {
            $this->loadQuizSettings();
        } elseif ($this->lesson) {
            $this->quizTitle = $this->lesson->title;
        }
    }

    public function refreshQuiz()
    {
        $this->quiz = $this->quizId
            ? Quiz::with('questions')->find($this->quizId)
            : null;
    }

    /* ==================== QUIZ SETTINGS ==================== */

    public function openQuizSettings()
    {
        $this->loadQuizSettings();
        $this->resetValidation();
        $this->showQuizSettings = true;
    }

    public function closeQuizSettings()
    {
        $this->showQuizSettings = false;
    }

    private function loadQuizSettings()
    {
        if ($this->quiz) {
            $this->quizTitle = $this->quiz->title;
            $this->quizDescription = $this->quiz->description;
            $this->quizInstructions = $this->quiz->instructions;
            $this->timeLimit = $this->quiz->time_limit;
            $this->passingScore = $this->quiz->passing_score;
            $this->maxAttempts = $this->quiz->max_attempts;
            $this->questionPoolSize = $this->quiz->question_pool_size;
            $this->showCorrectAnswers = $this->quiz->show_correct_answers;
            $this->randomizeQuestions = $this->quiz->randomize_questions;
            $this->randomizeOptions = $this->quiz->randomize_options;
        }
    }

    public function saveQuizSettings()
    {
        $this->validate([
            'quizTitle' => 'required|min:3|max:255',
            'quizDescription' => 'nullable|max:500',
            'quizInstructions' => 'nullable|max:1000',
            'timeLimit' => 'nullable|integer|min:1|max:1440',
            'passingScore' => 'required|integer|min:0|max:100',
            'maxAttempts' => 'nullable|integer|min:1',
            'questionPoolSize' => 'nullable|integer|min:1',
        ], [
            'questionPoolSize.min' => 'Pool size must be at least 1 (leave empty to use all questions).',
        ]);

        $data = [
            'title' => $this->quizTitle,
            'description' => $this->quizDescription,
            'instructions' => $this->quizInstructions,
            'time_limit' => $this->timeLimit ?: null,
            'passing_score' => (int) $this->passingScore,
            'max_attempts' => $this->maxAttempts ?: null,
            'question_pool_size' => $this->questionPoolSize ?: null,
            'show_correct_answers' => (bool) $this->showCorrectAnswers,
            'randomize_questions' => (bool) $this->randomizeQuestions,
            'randomize_options' => (bool) $this->randomizeOptions,
        ];

        try {
            if ($this->quiz) {
                $this->quiz->update($data);
            } else {
                $this->quiz = Quiz::create($data + [
                    'lesson_id' => $this->lessonId,
                    'course_id' => $this->lesson?->chapter?->course_id,
                ]);
                $this->quizId = $this->quiz->id;
            }

            session()->flash('success', 'Quiz settings saved successfully!');
            $this->closeQuizSettings();
            $this->refreshQuiz();
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to save quiz settings: ' . $e->getMessage());
        }
    }

    public function togglePublish()
    {
        if (!$this->quiz) {
            session()->flash('error', 'Please create quiz settings first.');
            return;
        }

        if (!$this->quiz->is_published && $this->quiz->questions->count() === 0) {
            session()->flash('error', 'Please add at least one question before publishing.');
            return;
        }

        $this->quiz->update(['is_published' => !$this->quiz->is_published]);

        $status = $this->quiz->is_published ? 'published' : 'unpublished';
        session()->flash('success', "Quiz {$status} successfully!");
        $this->refreshQuiz();
    }

    /* ==================== QUESTION MANAGEMENT ==================== */

    private function findQuestion($questionId): Question
    {
        return Question::where('quiz_id', $this->quizId)->findOrFail($questionId);
    }

    public function openAddQuestion()
    {
        if (!$this->quiz) {
            session()->flash('error', 'Please create quiz settings first.');
            $this->openQuizSettings();
            return;
        }

        $this->resetQuestionForm();
        $this->showAddQuestion = true;
    }

    public function closeAddQuestion()
    {
        $this->showAddQuestion = false;
        $this->resetQuestionForm();
    }

    public function saveQuestion(MediaService $media)
    {
        $this->validate([
            'questionType' => 'required|in:' . implode(',', Question::TYPES),
            'questionText' => 'required|min:5',
            'questionExplanation' => 'nullable|max:1000',
            'questionImage' => 'nullable|image|max:' . config('lms.uploads.max_kb.image'),
            'questionPoints' => 'required|integer|min:1|max:1000',
            'questionCategory' => 'nullable|string|max:100',
            'questionDifficulty' => 'required|in:' . implode(',', Question::DIFFICULTIES),
        ]);

        if ($this->questionType === 'multiple_choice') {
            $this->validate(['options' => 'array|min:2', 'options.*' => 'required|string|max:500'], [
                'options.*.required' => 'Every option needs text (remove empty ones).',
            ]);

            if (empty($this->correctAnswers)) {
                $this->addError('correctAnswers', 'Please tick at least one correct answer.');
                return;
            }
        }

        try {
            $imagePath = $this->existingQuestionImage;
            $newImage = null;
            if ($this->questionImage) {
                $media->delete($this->existingQuestionImage);
                $imagePath = $newImage = $media->store(
                    $this->questionImage, 'questions/images', 'question_image', null, $this->quiz->organizationId()
                );
            }

            $data = [
                'quiz_id' => $this->quiz->id,
                'type' => $this->questionType,
                'category' => trim((string) $this->questionCategory) ?: null,
                'difficulty' => $this->questionDifficulty,
                'question_text' => $this->questionText,
                'explanation' => $this->questionExplanation,
                'image' => $imagePath,
                'points' => (int) $this->questionPoints,
                'options' => null,
                'correct_answers' => null,
                'sample_answer' => null,
            ];

            if ($this->questionType === 'multiple_choice') {
                $data['options'] = array_values(array_map('trim', $this->options));
                $correct = array_values(array_unique(array_map('intval', $this->correctAnswers)));
                sort($correct);
                $data['correct_answers'] = array_values(array_filter($correct, fn ($i) => $i < count($data['options'])));
            } elseif ($this->questionType === 'true_false') {
                $data['options'] = ['True', 'False'];
                $data['correct_answers'] = [$this->trueFalseAnswer === 'false' ? 'false' : 'true'];
            } else {
                $data['sample_answer'] = $this->sampleAnswer ?: null;
            }

            if ($this->editingQuestionId) {
                $question = $this->findQuestion($this->editingQuestionId);
                $question->update($data);
                session()->flash('success', 'Question updated successfully!');
            } else {
                $data['order'] = (int) $this->quiz->questions()->max('order') + 1;
                $question = Question::create($data);
                session()->flash('success', 'Question added successfully!');
            }

            if ($newImage) {
                $media->assign($newImage, $question);
            }

            $this->closeAddQuestion();
            $this->refreshQuiz();
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Failed to save question: ' . $e->getMessage());
        }
    }

    public function editQuestion($questionId)
    {
        $question = $this->findQuestion($questionId);
        $this->resetQuestionForm();

        $this->editingQuestionId = $question->id;
        $this->questionType = $question->type;
        $this->questionText = $question->question_text;
        $this->questionExplanation = $question->explanation;
        $this->existingQuestionImage = $question->image;
        $this->questionPoints = $question->points;
        $this->questionCategory = $question->category;
        $this->questionDifficulty = $question->difficulty ?: 'medium';

        if ($question->isMultipleChoice()) {
            $this->options = $question->options ?: ['', ''];
            $this->correctAnswers = array_map('strval', (array) $question->correct_answers);
        } elseif ($question->isTrueFalse()) {
            $this->trueFalseAnswer = $question->correct_answers[0] ?? 'true';
        } else {
            $this->sampleAnswer = $question->sample_answer;
        }

        $this->showAddQuestion = true;
    }

    public function duplicateQuestion($questionId)
    {
        $question = $this->findQuestion($questionId);
        $copy = $question->replicate(['image']);
        $copy->order = (int) $this->quiz->questions()->max('order') + 1;
        $copy->save();

        session()->flash('success', 'Question duplicated.');
        $this->refreshQuiz();
    }

    public function deleteQuestion($questionId)
    {
        try {
            $this->findQuestion($questionId)->delete();

            session()->flash('success', 'Question deleted successfully!');
            $this->refreshQuiz();
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to delete question: ' . $e->getMessage());
        }
    }

    public function removeQuestionImage()
    {
        $this->questionImage = null;
    }

    public function removeExistingQuestionImage(MediaService $media)
    {
        if ($this->editingQuestionId && $this->existingQuestionImage) {
            $media->delete($this->existingQuestionImage);
            $this->findQuestion($this->editingQuestionId)->update(['image' => null]);
            $this->existingQuestionImage = null;
        }
    }

    public function addOption()
    {
        if (count($this->options) < 10) {
            $this->options[] = '';
        }
    }

    public function removeOption($index)
    {
        if (count($this->options) <= 2) {
            return;
        }

        unset($this->options[$index]);
        $this->options = array_values($this->options);

        // Re-map correct answers: drop the removed index, shift the ones after it.
        $this->correctAnswers = array_values(array_filter(array_map(function ($val) use ($index) {
            $val = (int) $val;
            if ($val === (int) $index) {
                return null;
            }
            return (string) ($val > $index ? $val - 1 : $val);
        }, $this->correctAnswers), fn ($v) => $v !== null));
    }

    public function updateQuestionOrder($orderedIds)
    {
        foreach (array_values((array) $orderedIds) as $index => $id) {
            Question::where('quiz_id', $this->quizId)->where('id', $id)->update(['order' => $index + 1]);
        }

        $this->refreshQuiz();
    }

    private function resetQuestionForm()
    {
        $this->editingQuestionId = null;
        $this->questionType = 'multiple_choice';
        $this->questionText = '';
        $this->questionExplanation = '';
        $this->questionImage = null;
        $this->existingQuestionImage = null;
        $this->questionPoints = 1;
        $this->questionCategory = '';
        $this->questionDifficulty = 'medium';
        $this->options = ['', '', '', ''];
        $this->correctAnswers = [];
        $this->trueFalseAnswer = 'true';
        $this->sampleAnswer = '';
        $this->resetValidation();
    }

    /* ==================== IMPORT ==================== */

    public function openImport()
    {
        if (!$this->quiz) {
            session()->flash('error', 'Please create quiz settings first.');
            $this->openQuizSettings();
            return;
        }

        $this->importFile = null;
        $this->importErrors = [];
        $this->resetValidation('importFile');
        $this->showImport = true;
    }

    public function closeImport()
    {
        $this->showImport = false;
        $this->importFile = null;
    }

    public function importQuestions(QuestionImporter $importer)
    {
        $this->validate([
            'importFile' => 'required|file|mimes:csv,txt,xlsx,xls|max:' . config('lms.uploads.max_kb.import'),
        ], [
            'importFile.required' => 'Choose a CSV or Excel file to import.',
            'importFile.mimes' => 'The file must be CSV (.csv) or Excel (.xlsx / .xls).',
        ]);

        try {
            $result = $importer->import(
                $this->quiz,
                $this->importFile->getRealPath(),
                $this->importFile->getClientOriginalExtension()
            );
        } catch (\Throwable $e) {
            report($e);
            $this->addError('importFile', 'Could not read the file: ' . $e->getMessage());
            return;
        }

        $this->importErrors = $result['errors'];
        $this->refreshQuiz();

        if ($result['created'] > 0) {
            session()->flash('success', "{$result['created']} " . str('question')->plural($result['created']) . ' imported'
                . (count($result['errors']) ? ', ' . count($result['errors']) . ' row(s) skipped.' : '.'));
        }

        if (empty($result['errors'])) {
            $this->closeImport();
        } elseif ($result['created'] === 0) {
            session()->flash('error', 'No questions were imported. Fix the rows listed below and try again.');
        }
    }

    /* ==================== RENDER ==================== */

    public function clearFilters()
    {
        $this->filterType = '';
        $this->filterCategory = '';
        $this->filterDifficulty = '';
    }

    public function render()
    {
        $questions = $this->quiz ? $this->quiz->questions : collect();

        $filtered = $questions
            ->when($this->filterType, fn ($c) => $c->where('type', $this->filterType))
            ->when($this->filterCategory, fn ($c) => $c->where('category', $this->filterCategory))
            ->when($this->filterDifficulty, fn ($c) => $c->where('difficulty', $this->filterDifficulty))
            ->values();

        // Categories already used in this organization, for the autocomplete list.
        $categorySuggestions = Question::query()
            ->whereNotNull('category')
            ->whereHas('quiz.course', fn ($q) => $q->where('organization_id', auth()->user()->organization_id))
            ->distinct()
            ->orderBy('category')
            ->limit(100)
            ->pluck('category');

        return view('livewire.quiz-builder', [
            'filteredQuestions' => $filtered,
            'isFiltered' => $this->filterType || $this->filterCategory || $this->filterDifficulty,
            'quizCategories' => $questions->pluck('category')->filter()->unique()->sort()->values(),
            'categorySuggestions' => $categorySuggestions,
            'pendingReviewCount' => $this->quiz ? $this->quiz->attempts()->pendingReview()->count() : 0,
            'attemptsCount' => $this->quiz ? $this->quiz->attempts()->submitted()->count() : 0,
        ]);
    }
}
