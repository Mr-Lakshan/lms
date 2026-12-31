<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\Chapter;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ForumTopic;
use App\Models\Lesson;
use App\Models\LiveClass;
use App\Models\Organization;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Phase 15: sample school for the browser tests (tests/Browser) and for user acceptance testing.
 * Only for an empty test database - it refuses to run in production or on a database with users.
 *
 *   php artisan migrate:fresh --seeder=BrowserTestSeeder   (with DB_DATABASE set to a test database)
 *
 * Sign-ins (password for all: Browser-Test-123):
 *   super@test.local, admin@test.local, teacher@test.local, student@test.local, student2@test.local
 */
class BrowserTestSeeder extends Seeder
{
    public const PASSWORD = 'Browser-Test-123';

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('BrowserTestSeeder is for test databases only (APP_ENV is production).');
        }
        if (User::query()->exists()) {
            throw new RuntimeException('BrowserTestSeeder needs an empty database. Run it with migrate:fresh on a test database.');
        }

        $password = Hash::make(self::PASSWORD);
        $user = fn (string $role, string $name, string $email, ?Organization $org) => User::create([
            'name' => $name, 'email' => $email, 'password' => $password, 'role' => $role,
            'organization_id' => $org?->id, 'is_active' => true, 'email_verified_at' => now(),
        ]);

        $user('super_admin', 'Sam Super', 'super@test.local', null);
        $org = Organization::create(['name' => 'Browser Test School', 'slug' => 'browser-test-school', 'email' => 'office@test.local', 'status' => 'active']);
        $admin = $user('org_admin', 'Asha Admin', 'admin@test.local', $org);
        $teacher = $user('teacher', 'Tara Teacher', 'teacher@test.local', $org);
        $student = $user('student', 'Sonu Student', 'student@test.local', $org);
        $student2 = $user('student', 'Riya Learner', 'student2@test.local', $org);

        $course = Course::create(['organization_id' => $org->id, 'teacher_id' => $teacher->id, 'title' => 'Web Basics',
            'description' => 'Learn how web pages are built, step by step.', 'level' => 'beginner', 'status' => 'published']);
        $chapter = Chapter::create(['course_id' => $course->id, 'title' => 'Getting started', 'order' => 1]);
        Lesson::create(['chapter_id' => $chapter->id, 'title' => 'What is HTML?', 'content_type' => 'text', 'order' => 1, 'duration_minutes' => 5,
            'content' => '<h2>HTML</h2><p>HTML describes the <strong>structure</strong> of a page.</p><ul><li>Headings</li><li>Paragraphs</li><li>Links</li></ul>']);
        Lesson::create(['chapter_id' => $chapter->id, 'title' => 'Useful link', 'content_type' => 'link', 'order' => 2,
            'external_url' => 'https://developer.mozilla.org/', 'content' => 'A good reference site.']);

        $quizLesson = Lesson::create(['chapter_id' => $chapter->id, 'title' => 'Check your knowledge', 'content_type' => 'quiz', 'order' => 3]);
        $quiz = Quiz::create(['lesson_id' => $quizLesson->id, 'title' => 'HTML quiz', 'passing_score' => 50, 'is_published' => true]);
        Question::create(['quiz_id' => $quiz->id, 'type' => 'multiple_choice', 'question_text' => 'What does HTML describe?', 'options' => ['Structure', 'Database', 'Server'], 'correct_answers' => ['0'], 'points' => 1, 'order' => 1]);
        Question::create(['quiz_id' => $quiz->id, 'type' => 'true_false', 'question_text' => 'A link is made with the <a> tag.', 'options' => ['True', 'False'], 'correct_answers' => ['true'], 'points' => 1, 'order' => 2]);

        $assignmentLesson = Lesson::create(['chapter_id' => $chapter->id, 'title' => 'Build a page', 'content_type' => 'assignment', 'order' => 4]);
        Assignment::create(['course_id' => $course->id, 'lesson_id' => $assignmentLesson->id, 'title' => 'Build a page', 'instructions' => 'Write a short page about yourself.',
            'submission_type' => 'text', 'max_marks' => 10, 'is_published' => true]);

        Course::create(['organization_id' => $org->id, 'teacher_id' => $teacher->id, 'title' => 'Design Thinking',
            'description' => 'Solve problems the way designers do.', 'level' => 'intermediate', 'status' => 'published']);

        Enrollment::create(['user_id' => $student->id, 'course_id' => $course->id]);
        Enrollment::create(['user_id' => $student2->id, 'course_id' => $course->id]);

        Announcement::create(['organization_id' => $org->id, 'course_id' => $course->id, 'user_id' => $teacher->id, 'title' => 'Welcome!', 'body' => 'Glad to have you in Web Basics.']);
        ForumTopic::create(['course_id' => $course->id, 'user_id' => $student->id, 'title' => 'Where do I start?', 'body' => 'Any tips for a beginner?', 'last_activity_at' => now()]);
        LiveClass::create(['organization_id' => $org->id, 'course_id' => $course->id, 'created_by' => $teacher->id, 'title' => 'Live Q&A',
            'platform' => 'other', 'join_url' => 'https://example.com/live', 'starts_at' => now()->addDays(2)->setTime(17, 0), 'duration_minutes' => 60]);

        $this->command?->info('Browser test school ready. Password for all sign-ins: ' . self::PASSWORD);
    }
}
