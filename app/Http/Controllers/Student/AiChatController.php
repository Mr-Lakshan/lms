<?php

namespace App\Http\Controllers\Student;

use App\Ai\AiException;
use App\Ai\AiService;
use App\Ai\StudyAssistant;
use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Services\ProgressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Study assistant chat (JSON endpoints used by the chat button on student pages). */
class AiChatController extends Controller
{
    private const PER_TEN_MINUTES = 20;

    public function __construct(private AiService $ai, private StudyAssistant $assistant)
    {
    }

    public function history(Request $request)
    {
        $this->ensureEnabled();
        $course = $this->course($request->integer('course') ?: null);

        return response()->json([
            'messages' => $this->assistant->history(auth()->user(), $course)->map(fn ($m) => ['role' => $m->role, 'content' => $m->content]),
        ]);
    }

    public function send(Request $request, ProgressService $progress)
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'message' => ['required', 'string', 'max:' . StudyAssistant::MAX_MESSAGE],
            'course' => ['nullable', 'integer'],
            'lesson' => ['nullable', 'integer'],
        ]);

        $user = auth()->user();
        $course = $this->course($data['course'] ?? null);
        $lesson = null;
        if ($course && ! empty($data['lesson'])) {
            $lesson = Lesson::with('chapter')->find($data['lesson']);
            // Only lessons of this course the student may open.
            if (! $lesson || $lesson->chapter?->course_id !== $course->id || ! $progress->canAccessLesson($user, $lesson)) {
                $lesson = null;
            }
        }

        $key = 'ai-chat:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, self::PER_TEN_MINUTES)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            return response()->json(['error' => "You've sent a lot of messages. Please wait {$minutes} " . str('minute')->plural($minutes) . '.'], 429);
        }
        RateLimiter::hit($key, 600);

        try {
            $reply = $this->assistant->reply($user, $data['message'], $course, $lesson);
        } catch (AiException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['reply' => $reply]);
    }

    public function clear(Request $request)
    {
        $this->ensureEnabled();
        $this->assistant->clear(auth()->user(), $this->course($request->integer('course') ?: null));

        return response()->json(['ok' => true]);
    }

    private function ensureEnabled(): void
    {
        abort_unless($this->ai->enabled(auth()->user()->organization, 'chatbot'), 404);
    }

    /** A published course of the student's organization, or null (general chat). */
    private function course(?int $id): ?Course
    {
        if (! $id) {
            return null;
        }

        return Course::where('organization_id', auth()->user()->organization_id)->where('status', 'published')->find($id);
    }
}
