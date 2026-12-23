<?php

namespace App\Ai;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Student chatbot: answers questions about the student's courses (and the lesson they're on)
 * and about using the LMS. Tutors rather than hands out quiz / assignment answers.
 * History is kept per student and course ("general" chat when no course).
 */
class StudyAssistant
{
    private const HISTORY = 12;          // earlier messages sent along for context
    public const MAX_MESSAGE = 1500;     // characters per student message

    public function __construct(private AiService $ai)
    {
    }

    public function history(User $user, ?Course $course, int $limit = 40)
    {
        return DB::table('ai_chat_messages')->where('user_id', $user->id)
            ->where('course_id', $course?->id)
            ->orderByDesc('id')->limit($limit)->get(['id', 'role', 'content', 'created_at'])->reverse()->values();
    }

    public function clear(User $user, ?Course $course): void
    {
        DB::table('ai_chat_messages')->where('user_id', $user->id)->where('course_id', $course?->id)->delete();
    }

    /** Send a message; returns the assistant's reply (both are saved). */
    public function reply(User $user, string $message, ?Course $course = null, ?Lesson $lesson = null): string
    {
        $message = Str::limit(trim($message), self::MAX_MESSAGE, '');

        $previous = $this->history($user, $course, self::HISTORY)
            ->map(fn ($m) => ['role' => $m->role, 'content' => $m->content])->all();
        // Providers want the conversation to start with the user.
        while ($previous && $previous[0]['role'] !== 'user') {
            array_shift($previous);
        }

        $answer = trim($this->ai->ask(
            $user->organization, $user, 'chatbot', $this->systemPrompt($user, $course, $lesson),
            array_merge($previous, [['role' => 'user', 'content' => $message]]), 700
        ));

        $now = now();
        DB::table('ai_chat_messages')->insert([
            ['organization_id' => $user->organization_id, 'user_id' => $user->id, 'course_id' => $course?->id, 'role' => 'user', 'content' => $message, 'created_at' => $now, 'updated_at' => $now],
            ['organization_id' => $user->organization_id, 'user_id' => $user->id, 'course_id' => $course?->id, 'role' => 'assistant', 'content' => $answer, 'created_at' => $now, 'updated_at' => $now],
        ]);

        return $answer;
    }

    private function systemPrompt(User $user, ?Course $course, ?Lesson $lesson): string
    {
        $org = $user->organization;
        $enrollments = Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])
            ->whereHas('course')->with('course:id,title')->get();
        $courses = $enrollments->isEmpty() ? '(none yet)' : $enrollments->map(fn ($e) => '- ' . $e->course->title . ' (' . ($e->status === 'completed' ? 'completed' : (int) $e->progress_percentage . '% done') . ')')->implode("\n");

        $prompt = <<<TXT
You are the study assistant of {$org->name}'s online learning platform, chatting with a student called {$this->firstName($user)}.
Today is {$this->today()}.

How to help:
- Explain clearly and simply, step by step, with short examples. Keep answers short (under 200 words) unless asked for more. Use plain text with simple lists; no tables.
- Answer in the language the student writes in.
- Be a tutor: for quiz questions, assignments or exams, don't give the final answers. Explain the idea, give hints or a similar worked example, and encourage the student to try.
- Use the course material below when it is relevant. If something isn't covered and you aren't sure, say so and suggest asking the teacher (Messages, or the course's Discussions).
- Never make up grades, deadlines, prices or facts about this school. You can't see or change marks, payments or accounts.
- Stay on learning and using the platform. Politely decline unrelated or inappropriate requests.

Using the platform (top menu): Courses = catalog to join courses; My Learning = enrolled courses; Assignments = work to hand in; My Progress = scores and reports; Certificates; Live Classes (join button opens 15 minutes before); Discussions = course forums; Messages = chat with teachers.
Profile menu (top right): Profile (name, photo, password, language, time zone), Achievements and Rewards (points and badges), Plans and Payments & invoices (paid courses), Notification settings.

The student's courses:
{$courses}
TXT;

        if ($course) {
            $outline = $course->chapters()->orderBy('order')->with(['lessons' => fn ($q) => $q->where('is_published', true)->orderBy('order')])->get()
                ->map(fn ($ch) => '- ' . $ch->title . ($ch->lessons->isNotEmpty() ? ': ' . $ch->lessons->pluck('title')->implode('; ') : ''))
                ->implode("\n");
            $prompt .= "\n\nThe student is in the course \"{$course->title}\"."
                . ($course->description ? "\nAbout the course: " . Str::limit(trim(strip_tags($course->description)), 600) : '')
                . ($outline ? "\nCourse outline:\n" . Str::limit($outline, 4000) : '');
        }

        if ($lesson) {
            $content = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $lesson->content), ENT_QUOTES | ENT_HTML5)));
            $prompt .= "\n\nThe student is looking at the lesson \"{$lesson->title}\" ({$lesson->type_label})."
                . ($content !== '' ? "\nLesson text:\n<lesson>\n" . Str::limit($content, 8000) . "\n</lesson>" : '');
        }

        return $prompt;
    }

    private function firstName(User $user): string
    {
        return strtok($user->name, ' ') ?: 'Student';
    }

    private function today(): string
    {
        return now()->format('l, j F Y');
    }
}
