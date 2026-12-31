<?php

namespace Tests\Feature\Security;

use App\Models;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;

/** Shared helpers for the Phase 15 security tests: list routes, fill their parameters, seed a school. */
trait WalksRoutes
{
    protected static array $publicRoutes = [
        '/', 'up', 'login', 'register', 'password.request', 'password.email', 'password.reset', 'password.store',
        'two-factor.challenge', 'two-factor.email', 'two-factor-challenge', 'certificates.verify', 'certificates.verify.form',
        'payments.webhook', 'storage.local', 'storage.local.upload', 'LaravelInstaller::', 'LaravelUpdater::',
        'livewire', 'default-livewire',
    ];

    protected function routes(): array
    {
        return collect(Router::getRoutes()->getRoutes())->reject(fn (Route $r) => str_starts_with($r->uri(), 'livewire-'))->values()->all();
    }

    protected function roles(Route $route): ?array
    {
        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && preg_match('/^(role|App\\\\Http\\\\Middleware\\\\CheckRole):(.+)$/', $m, $x)) {
                return explode(',', $x[2]);
            }
        }

        return null;
    }

    protected function isPublic(Route $route): bool
    {
        $id = $route->getName() ?? $route->uri();
        foreach (self::$publicRoutes as $p) {
            if ($id === $p || (str_ends_with($p, '::') && str_starts_with($id, $p))) {
                return true;
            }
        }

        return false;
    }

    /** A plausible form so validation doesn't hide a missing school check. */
    protected function payloadFor(Route $route): array
    {
        return [
            'title' => 'Changed', 'name' => 'Changed', 'body' => 'Changed body text', 'description' => 'Changed',
            'status' => 'published', 'marks' => 1, 'feedback' => 'x', 'score' => 1, 'reason' => 'x', 'note' => 'x',
            'email' => 'changed@example.com', 'role' => 'student', 'is_active' => 0, 'points' => 1, 'cost' => 1,
            'starts_at' => now()->addDay()->format('Y-m-d H:i'), 'duration_minutes' => 30, 'platform' => 'other',
            'join_url' => 'https://example.com/x', 'content_type' => 'text', 'content' => 'x', 'order' => [],
            'user_ids' => [], 'course_ids' => [], 'price' => 1, 'interval_months' => 1, 'access' => 'all', 'criteria' => 'manual',
        ];
    }

    /** Models bound into the route from the seeded school. */
    protected function boundModels(Route $route, array $params): array
    {
        $out = [];
        foreach ($route->signatureParameters(['subClass' => UrlRoutable::class]) as $p) {
            $class = $p->getType()?->getName();
            if (isset($params['models'][$class])) {
                $out[] = $params['models'][$class];
            }
        }

        return $out;
    }

    protected function url(Route $route, array $params): ?string
    {
        $values = [];
        $bound = collect($route->signatureParameters(['subClass' => UrlRoutable::class]))->mapWithKeys(fn ($p) => [$p->getName() => $p->getType()?->getName()]);
        foreach ($route->parameterNames() as $name) {
            $class = $bound[$name] ?? null;
            if ($class && isset($params['models'][$class])) {
                $values[$name] = $params['models'][$class]->getRouteKey();
            } elseif (array_key_exists($name, $params['scalars'])) {
                $values[$name] = $params['scalars'][$name];
            } elseif (! str_contains($route->uri(), '{' . $name . '?}')) {
                return null; // unknown required parameter
            }
        }

        return url(preg_replace('/\{\w+\?\}/', '', strtr($route->uri(), collect($values)->mapWithKeys(fn ($v, $k) => ['{' . $k . '}' => $v, '{' . $k . '?}' => $v])->all())));
    }

    /** One school with a record of every kind. Returns [params, users by role]. */
    protected function seedSchool(string $name = 'Demo School', bool $withRecords = true, string $taint = ''): array
    {
        $t = fn (string $text) => $text . $taint;
        $org = Organization::create(['name' => $t($name), 'status' => 'active']);
        $users = [
            'super_admin' => User::where('role', 'super_admin')->first() ?? $this->makeUser('super_admin'),
            'org_admin' => $this->makeUser('org_admin', $org, ['name' => $t('Admin')]),
            'teacher' => $this->makeUser('teacher', $org, ['name' => $t('Teacher')]),
            'student' => $this->makeUser('student', $org, ['name' => $t('Student')]),
        ];
        if (! $withRecords) {
            return [[], $users];
        }
        $this->org = $org;
        $this->teacher = $users['teacher'];
        $this->student = $users['student'];

        $course = $this->makeCourse(['title' => $t('Intro to Testing'), 'description' => $t('About testing')]);
        $lesson = $this->makeLesson($course, ['title' => $t('Lesson One'), 'content' => '<p>Hello</p>' . $taint]);
        $quiz = $this->makeQuiz($course);
        $enrollment = Models\Enrollment::create(['user_id' => $users['student']->id, 'course_id' => $course->id]);
        $attempt = Models\QuizAttempt::create(['quiz_id' => $quiz->id, 'user_id' => $users['student']->id, 'started_at' => now()->subMinutes(5), 'completed_at' => now(), 'status' => 'completed', 'score' => 1, 'max_score' => 10, 'percentage' => 10, 'passed' => false]);
        $response = Models\QuestionResponse::create(['quiz_attempt_id' => $attempt->id, 'question_id' => $quiz->questions->last()->id, 'answer' => 'An essay', 'is_correct' => null, 'points_earned' => 0]);
        $assignment = Models\Assignment::create(['course_id' => $course->id, 'lesson_id' => $lesson->id, 'title' => $t('Essay'), 'instructions' => $t('Write it'), 'submission_type' => 'text', 'max_marks' => 10, 'is_published' => true]);
        $submission = Models\AssignmentSubmission::create(['assignment_id' => $assignment->id, 'user_id' => $users['student']->id, 'status' => 'submitted', 'submitted_at' => now(), 'text_answer' => $t('My essay')]);
        $live = Models\LiveClass::create(['organization_id' => $org->id, 'course_id' => $course->id, 'created_by' => $users['teacher']->id, 'title' => $t('Live'), 'platform' => 'other', 'join_url' => 'https://example.com/live', 'starts_at' => now()->addDay(), 'duration_minutes' => 60]);
        $announcement = Models\Announcement::create(['organization_id' => $org->id, 'course_id' => $course->id, 'user_id' => $users['teacher']->id, 'title' => $t('Hello'), 'body' => $t('Body')]);
        $topic = Models\ForumTopic::create(['course_id' => $course->id, 'user_id' => $users['student']->id, 'title' => $t('Question'), 'body' => $t('Body'), 'last_activity_at' => now()]);
        $post = Models\ForumPost::create(['topic_id' => $topic->id, 'user_id' => $users['student']->id, 'body' => $t('Reply')]);
        $certificate = Models\Certificate::create(['user_id' => $users['student']->id, 'course_id' => $course->id, 'organization_id' => $org->id, 'enrollment_id' => $enrollment->id, 'certificate_number' => 'C-' . $org->id, 'verification_code' => 'V' . $org->id . 'X', 'issued_at' => now(), 'student_name' => $users['student']->name, 'course_title' => $course->title, 'organization_name' => $org->name]);
        $plan = Models\SubscriptionPlan::create(['organization_id' => $org->id, 'name' => $t('All Access'), 'price' => 499, 'interval_months' => 1, 'access' => 'all', 'is_active' => true]);
        $payment = Models\Payment::create(['organization_id' => $org->id, 'user_id' => $users['student']->id, 'purpose' => 'course', 'course_id' => $course->id, 'description' => 'Course', 'amount' => 100, 'tax' => 0, 'total' => 100, 'currency' => 'INR', 'gateway' => 'offline', 'status' => 'paid', 'paid_at' => now()]);
        $invoice = Models\Invoice::create(['organization_id' => $org->id, 'payment_id' => $payment->id, 'user_id' => $users['student']->id, 'number' => 'INV-' . $org->id, 'issued_at' => now(), 'data' => [], 'subtotal' => 100, 'tax_rate' => 0, 'tax' => 0, 'total' => 100, 'currency' => 'INR']);
        $badge = Models\Badge::create(['organization_id' => $org->id, 'name' => $t('Star'), 'criteria' => 'manual']);
        $reward = Models\Reward::create(['organization_id' => $org->id, 'title' => $t('Sticker'), 'cost' => 100, 'icon' => '🎁', 'is_active' => true]);
        $redemption = Models\RewardRedemption::create(['organization_id' => $org->id, 'reward_id' => $reward->id, 'user_id' => $users['student']->id, 'reward_title' => $t('Sticker'), 'points' => 100, 'status' => 'pending']);
        $staffRole = Models\StaffRole::create(['organization_id' => $org->id, 'name' => $t('Helper'), 'permissions' => ['grading']]);
        $deletion = Models\DeletionRequest::create(['organization_id' => $org->id, 'user_id' => $users['student']->id, 'reason' => $t('Reason')]);
        $conversation = Models\Conversation::create(['organization_id' => $org->id, 'subject' => $t('Hi'), 'created_by' => $users['student']->id]);
        $conversation->participants()->attach([$users['student']->id, $users['teacher']->id]);
        Models\Message::create(['conversation_id' => $conversation->id, 'user_id' => $users['student']->id, 'body' => $t('Message')]);

        $models = [];
        foreach ([$course, $lesson, $quiz, $enrollment, $attempt, $response, $assignment, $submission, $live, $announcement, $topic, $post, $certificate, $plan, $payment, $invoice, $badge, $reward, $redemption, $staffRole, $deletion, $conversation, $org, $users['student']] as $m) {
            $models[$m::class] = $m;
        }

        return [[
            'models' => $models,
            'scalars' => ['quizId' => $quiz->id, 'code' => $certificate->verification_code, 'id' => '1', 'gateway' => 'razorpay', 'type' => 'csv', 'tab' => 'overview', 'section' => 'general', 'name' => 'x', 'index' => 0, 'token' => 'x', 'hash' => 'x', 'path' => 'x.txt', 'filename' => 'x'],
        ], $users];
    }
}
