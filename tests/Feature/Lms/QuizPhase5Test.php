<?php

namespace Tests\Feature\Lms;

use App\Livewire\QuizBuilder;
use App\Livewire\TakeQuiz;
use App\Models\Organization;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\QuestionImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class QuizPhase5Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->autoEnrollStudent = true;
        $this->setUpOrganization();
    }

    /* ---------- 5.1 / 5.2 Builder & question bank ---------- */

    public function test_builder_creates_essay_question_with_category_and_difficulty(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse(), [], false);
        $this->actingAs($this->admin);

        Livewire::test(QuizBuilder::class, ['lessonId' => $quiz->lesson_id])
            ->call('openAddQuestion')
            ->set('questionType', 'essay')
            ->set('questionText', 'Discuss the causes of inflation.')
            ->set('questionCategory', 'Economics')
            ->set('questionDifficulty', 'hard')
            ->set('questionPoints', 10)
            ->set('sampleAnswer', 'Demand-pull, cost-push...')
            ->call('saveQuestion')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('questions', [
            'quiz_id' => $quiz->id, 'type' => 'essay', 'category' => 'Economics', 'difficulty' => 'hard', 'points' => 10,
        ]);
    }

    public function test_mcq_requires_a_correct_answer_and_remove_option_remaps_answers(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse(), [], false);
        $this->actingAs($this->admin);

        $component = Livewire::test(QuizBuilder::class, ['lessonId' => $quiz->lesson_id])
            ->call('openAddQuestion')
            ->set('questionText', 'Which are fruits?')
            ->set('options', ['Apple', 'Carrot', 'Banana', 'Potato'])
            ->call('saveQuestion')
            ->assertHasErrors('correctAnswers')
            ->set('correctAnswers', ['0', '2'])
            ->call('removeOption', 1) // remove "Carrot": Banana moves from 2 -> 1
            ->assertSet('correctAnswers', ['0', '1'])
            ->call('saveQuestion')
            ->assertHasNoErrors();

        $q = Question::where('question_text', 'Which are fruits?')->firstOrFail();
        $this->assertSame(['Apple', 'Banana', 'Potato'], $q->options);
        $this->assertSame([0, 1], $q->correct_answers);
    }

    public function test_builder_filters_by_type_category_and_difficulty(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse());
        $quiz->questions[0]->update(['category' => 'Geo', 'difficulty' => 'easy']);
        $this->actingAs($this->admin);

        Livewire::test(QuizBuilder::class, ['lessonId' => $quiz->lesson_id])
            ->assertSee('Showing 4 of 4')
            ->set('filterCategory', 'Geo')
            ->assertSee('Showing 1 of 4')
            ->call('clearFilters')
            ->set('filterType', 'essay')
            ->assertSee('Showing 1 of 4')
            ->set('filterDifficulty', 'hard')
            ->assertSee('No questions match');
    }

    public function test_builder_is_blocked_for_other_organizations(): void
    {
        $other = Organization::create(['name' => 'Other']);
        $quiz = $this->makeQuiz($this->makeCourse([], $other, $this->makeUser('teacher', $other)));
        $this->actingAs($this->admin);

        Livewire::test(QuizBuilder::class, ['quizId' => $quiz->id])->assertForbidden();
    }

    public function test_csv_import_creates_valid_rows_and_reports_bad_ones(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse(), [], false);
        $csv = implode("\n", [
            "\xEF\xBB\xBFtype,question,option_a,option_b,option_c,correct,points,category,difficulty,explanation,sample_answer",
            'mcq,What is 2 + 2?,3,4,5,B,1,Maths,easy,,',
            'multiple_choice,Pick the vowels please,A,B,E,"A,C",2,Letters,medium,,',
            'tf,Water boils at 100C at sea level,,,,true,1,Science,,,',
            'essay,Describe your favourite book,,,,,5,English,hard,,Any well argued answer',
            'mcq,This one has a bad answer,x,y,,D,1,,,,',
            'unknown,What type is this?,,,,,1,,,,',
            ',,,,,,,,,,',
        ]);
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $csv);

        $result = app(QuestionImporter::class)->import($quiz, $path, 'csv');

        $this->assertSame(4, $result['created']);
        $this->assertSame([6, 7], array_keys($result['errors']));

        $multi = $quiz->questions()->where('question_text', 'Pick the vowels please')->first();
        $this->assertSame([0, 2], $multi->correct_answers);
        $this->assertSame(['true'], $quiz->questions()->where('type', 'true_false')->first()->correct_answers);
        $this->assertSame('hard', $quiz->questions()->where('type', 'essay')->first()->difficulty);
    }

    public function test_xlsx_import_and_template_download(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse(), [], false);
        $this->actingAs($this->admin);

        $this->get(route('admin.quizzes.import-template'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $sheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet->getActiveSheet()->fromArray([
            ['type', 'question', 'option_a', 'option_b', 'correct', 'points'],
            ['multiple_choice', 'Excel imported question', 'Yes', 'No', 'A', 3],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'xlsx') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sheet))->save($path);

        Livewire::test(QuizBuilder::class, ['lessonId' => $quiz->lesson_id])
            ->call('openImport')
            ->set('importFile', UploadedFile::fake()->createWithContent('questions.xlsx', file_get_contents($path)))
            ->call('importQuestions')
            ->assertHasNoErrors()
            ->assertSet('showImport', false);

        $this->assertDatabaseHas('questions', ['quiz_id' => $quiz->id, 'question_text' => 'Excel imported question', 'points' => 3]);
    }

    /* ---------- 5.3 Taking & grading ---------- */

    public function test_question_pool_draws_a_fixed_random_subset_per_attempt(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse(), ['question_pool_size' => 2, 'randomize_questions' => true]);
        $this->actingAs($this->student);

        $component = Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id]);
        $order = $component->get('questionOrder');

        $this->assertCount(2, $order);
        $attempt = QuizAttempt::firstOrFail();
        $this->assertSame($order, $attempt->question_ids);

        // Re-opening resumes with the same questions.
        $this->assertSame($order, Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])->get('questionOrder'));
    }

    public function test_auto_graded_quiz_marks_correct_answers_including_multi_select(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse(), [], false);
        [$single, $multi, $tf] = $quiz->questions->all();
        $this->actingAs($this->student);

        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])
            ->set("answers.{$single->id}", '1')
            ->set("answers.{$multi->id}", ['2', '0'])   // order and string types shouldn't matter
            ->set("answers.{$tf->id}", 'true')
            ->call('submitQuiz')
            ->assertRedirect();

        $attempt = QuizAttempt::firstOrFail();
        $this->assertSame('graded', $attempt->status);
        $this->assertSame(5, $attempt->score);
        $this->assertTrue($attempt->passed);
    }

    public function test_essay_attempt_waits_for_review_then_teacher_grades_it(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse(), ['max_attempts' => 1]);
        [$single, $multi, $tf, $essay] = $quiz->questions->all();

        $this->actingAs($this->student);
        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])
            ->set("answers.{$single->id}", '1')
            ->set("answers.{$multi->id}", ['0'])           // wrong
            ->set("answers.{$tf->id}", 'true')
            ->set("answers.{$essay->id}", 'Tests give confidence when refactoring.')
            ->call('submitQuiz');

        $attempt = QuizAttempt::firstOrFail();
        $this->assertSame('completed', $attempt->status);   // awaiting review
        $this->assertNull($attempt->passed);
        $this->assertSame(3, $attempt->score);

        $this->get(route('quizzes.result', $attempt))->assertOk()->assertSee('Awaiting review');
        $this->get(route('quizzes.history'))->assertOk()->assertSee('Awaiting review');

        // Teacher grades the essay with partial credit.
        $this->actingAs($this->teacher);
        $this->get(route('admin.grading.index'))->assertOk()->assertSee($this->student->name);
        $this->get(route('admin.grading.show', $attempt))->assertOk()->assertSee('Needs grading');

        $essayResponse = $attempt->responses()->where('question_id', $essay->id)->first();

        $this->put(route('admin.grading.update', $attempt), [
            'grades' => [$essayResponse->id => ['points' => 99]],
        ])->assertSessionHasErrors("grades.{$essayResponse->id}.points");

        $this->put(route('admin.grading.update', $attempt), [
            'grades' => [$essayResponse->id => ['points' => 4, 'feedback' => 'Good, add an example.']],
            'attempt_feedback' => 'Nice work overall.',
        ])->assertRedirect(route('admin.grading.show', $attempt));

        $attempt->refresh();
        $this->assertSame('graded', $attempt->status);
        $this->assertSame(7, $attempt->score);           // 2 + 0 + 1 + 4
        $this->assertSame(10, $attempt->max_score);
        $this->assertTrue($attempt->passed);              // 70% >= 60%
        $this->assertSame($this->teacher->id, $attempt->graded_by);
        $this->assertSame('Good, add an example.', $essayResponse->fresh()->feedback);

        // Student sees the grade and feedback; max_attempts=1 now blocks a retake.
        $this->actingAs($this->student);
        $this->get(route('quizzes.result', $attempt))->assertOk()
            ->assertSee('Passed')->assertSee('Partial credit')->assertSee('Good, add an example.')->assertSee('Nice work overall.')
            ->assertDontSee('Retake Quiz');
        $this->assertFalse($quiz->fresh()->canUserAttempt($this->student->id));
    }

    public function test_max_attempts_is_enforced_for_fully_auto_graded_quizzes(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse(), ['max_attempts' => 1], false);
        $this->actingAs($this->student);

        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])->call('submitQuiz');
        $this->assertSame('graded', QuizAttempt::first()->status);

        // Second visit redirects to the result instead of starting attempt #2.
        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])->assertRedirect();
        $this->assertSame(1, QuizAttempt::count());
    }

    public function test_blank_essay_is_scored_zero_without_review(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse());
        $this->actingAs($this->student);

        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])->call('submitQuiz');

        $this->assertSame('graded', QuizAttempt::first()->status);
    }

    public function test_teacher_cannot_grade_attempts_on_another_teachers_course(): void
    {
        $otherTeacher = $this->makeUser('teacher', $this->org);
        $quiz = $this->makeQuiz($this->makeCourse([], null, $otherTeacher));
        $attempt = QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $this->student->id, 'started_at' => now(), 'completed_at' => now(), 'status' => 'completed']);

        $this->actingAs($this->teacher);
        $this->get(route('admin.grading.show', $attempt))->assertForbidden();
        $this->get(route('admin.grading.index'))->assertOk()->assertDontSee($quiz->title);

        // The org admin can.
        $this->actingAs($this->admin)->get(route('admin.grading.show', $attempt))->assertOk();
    }

    public function test_course_level_quiz_can_be_taken(): void
    {
        $course = $this->makeCourse();
        $quiz = Quiz::create(['course_id' => $course->id, 'title' => 'Final Exam', 'passing_score' => 50, 'is_published' => true]);
        Question::create(['quiz_id' => $quiz->id, 'type' => 'true_false', 'question_text' => 'Final exams are fun', 'options' => ['True', 'False'], 'correct_answers' => ['true'], 'points' => 1, 'order' => 1]);
        $q = $quiz->questions()->first();

        $this->actingAs($this->student);
        Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id])
            ->set("answers.{$q->id}", 'true')
            ->call('submitQuiz');

        $this->assertTrue(QuizAttempt::firstOrFail()->passed);
    }

    public function test_options_are_shuffled_per_attempt_when_enabled(): void
    {
        $quiz = $this->makeQuiz($this->makeCourse(), ['randomize_options' => true], false);
        $question = Question::create(['quiz_id' => $quiz->id, 'type' => 'multiple_choice', 'question_text' => 'Many options here', 'options' => range('a', 'j'), 'correct_answers' => [0], 'points' => 1, 'order' => 9]);
        $this->actingAs($this->student);

        $component = Livewire::test(TakeQuiz::class, ['quizId' => $quiz->id]);
        $order = $component->instance()->optionOrder($question);

        $this->assertEqualsCanonicalizing(range(0, 9), $order);
        $this->assertNotSame(range(0, 9), $order);
        $this->assertSame($order, $component->instance()->optionOrder($question)); // stable
    }
}
