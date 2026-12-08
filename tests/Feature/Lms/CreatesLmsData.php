<?php

namespace Tests\Feature\Lms;

use App\Models\Chapter;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Organization;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;

trait CreatesLmsData
{
    protected Organization $org;
    protected User $admin;
    protected User $teacher;
    protected User $student;

    /** Enroll $this->student in every course made with makeCourse(). */
    protected bool $autoEnrollStudent = false;

    protected function setUpOrganization(string $name = 'Demo School'): void
    {
        $this->org = Organization::create(['name' => $name, 'status' => 'active']);
        $this->admin = $this->makeUser('org_admin', $this->org);
        $this->teacher = $this->makeUser('teacher', $this->org);
        $this->student = $this->makeUser('student', $this->org);
    }

    protected function makeUser(string $role, ?Organization $org = null, array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'role' => $role,
            'organization_id' => $org?->id,
            'is_active' => true,
        ], $attrs));
    }

    protected function makeCourse(array $attrs = [], ?Organization $org = null, ?User $teacher = null): Course
    {
        $org ??= $this->org;

        $course = Course::create(array_merge([
            'organization_id' => $org->id,
            'teacher_id' => ($teacher ?? $this->teacher)->id,
            'title' => 'Intro to Testing',
            'description' => 'A course about testing things properly.',
            'level' => 'beginner',
            'status' => 'published',
        ], $attrs));

        if ($this->autoEnrollStudent && $org->is($this->org)) {
            \App\Models\Enrollment::create(['user_id' => $this->student->id, 'course_id' => $course->id]);
        }

        return $course;
    }

    protected function makeLesson(Course $course, array $attrs = []): Lesson
    {
        $chapter = $course->chapters()->first() ?? Chapter::create(['course_id' => $course->id, 'title' => 'Chapter One', 'order' => 1]);

        return Lesson::create(array_merge([
            'chapter_id' => $chapter->id,
            'title' => 'Lesson One',
            'content_type' => 'text',
            'content' => '<p>Hello</p>',
            'order' => $chapter->lessons()->count() + 1,
        ], $attrs));
    }

    /** A published quiz on a quiz lesson with one question of each auto type plus an essay. */
    protected function makeQuiz(Course $course, array $attrs = [], bool $withEssay = true): Quiz
    {
        $lesson = $this->makeLesson($course, ['title' => 'Quiz Lesson', 'content_type' => 'quiz']);

        $quiz = Quiz::create(array_merge([
            'lesson_id' => $lesson->id,
            'title' => 'Chapter Quiz',
            'passing_score' => 60,
            'is_published' => true,
        ], $attrs));

        Question::create(['quiz_id' => $quiz->id, 'type' => 'multiple_choice', 'question_text' => 'Pick the capital of France', 'options' => ['Berlin', 'Paris', 'Rome'], 'correct_answers' => ['1'], 'points' => 2, 'order' => 1]);
        Question::create(['quiz_id' => $quiz->id, 'type' => 'multiple_choice', 'question_text' => 'Pick the prime numbers', 'options' => ['2', '4', '7'], 'correct_answers' => [0, 2], 'points' => 2, 'order' => 2]);
        Question::create(['quiz_id' => $quiz->id, 'type' => 'true_false', 'question_text' => 'The sky is blue on a clear day', 'options' => ['True', 'False'], 'correct_answers' => ['true'], 'points' => 1, 'order' => 3]);

        if ($withEssay) {
            Question::create(['quiz_id' => $quiz->id, 'type' => 'essay', 'question_text' => 'Explain why tests matter', 'sample_answer' => 'Confidence', 'points' => 5, 'order' => 4]);
        }

        return $quiz->fresh('questions');
    }
}
