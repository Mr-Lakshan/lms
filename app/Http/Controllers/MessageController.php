<?php

namespace App\Http\Controllers;

use App\Notifications\NewMessageNotification;
use Illuminate\Support\Facades\Notification;
use App\Models\Conversation;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Private messages between teachers/admins and students.
 *
 * Who can start a conversation with whom:
 *  - org admin → anyone in the organization
 *  - teacher   → students enrolled in the teacher's courses, and staff of the organization
 *  - student   → teachers of courses they are enrolled in, and org admins
 * Anyone in a conversation can reply.
 */
class MessageController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $conversations = Conversation::forUser($user)
            ->with(['participants', 'latestMessage.sender', 'course'])
            ->whereNotNull('last_message_at')
            ->latest('last_message_at')
            ->paginate(20);

        return view('messages.index', compact('conversations', 'user'));
    }

    public function create(Request $request)
    {
        $user = auth()->user();
        $groups = $this->recipientGroups($user);

        return view('messages.create', [
            'groups' => $groups,
            'courses' => $user->isStudent() ? collect() : Course::manageableBy($user)->orderBy('title')->get(['id', 'title']),
            'selectedTo' => $request->input('to'),
            'selectedCourse' => $request->integer('course') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'to' => 'required|string',
            'course_id' => 'nullable|integer',
            'subject' => 'nullable|string|max:255',
            'body' => 'required|string|max:10000',
        ], [
            'to.required' => 'Choose who to send the message to.',
            'body.required' => 'Write a message.',
        ]);

        $course = ! empty($validated['course_id'])
            ? Course::where('organization_id', $user->organization_id)->find($validated['course_id'])
            : null;

        // "All students of a course" (staff only)
        if ($validated['to'] === 'all') {
            if (! $course || ! $course->isManageableBy($user)) {
                return back()->withErrors(['to' => 'Choose one of your courses to message all of its students.'])->withInput();
            }

            $students = User::whereIn('id', Enrollment::where('course_id', $course->id)
                ->whereIn('status', ['active', 'completed'])->select('user_id'))
                ->where('is_active', true)
                ->get();

            if ($students->isEmpty()) {
                return back()->withErrors(['to' => 'This course has no students yet.'])->withInput();
            }

            DB::transaction(function () use ($students, $user, $course, $validated) {
                foreach ($students as $student) {
                    $conversation = Conversation::between($user, $student, $course->id, $validated['subject'] ?? null);
                    $this->post($conversation, $user, $validated['body']);
                }
            });

            return redirect()->route('messages.index')
                ->with('success', "Message sent to {$students->count()} " . str('student')->plural($students->count()) . " of {$course->title}.");
        }

        $recipient = User::where('organization_id', $user->organization_id)->find((int) $validated['to']);

        if (! $recipient || ! $this->canMessage($user, $recipient)) {
            return back()->withErrors(['to' => 'You can\'t send a message to this person.'])->withInput();
        }

        // Only keep the course link when it's a course both people belong to.
        $courseId = $course && $this->sharesCourse($user, $recipient, $course) ? $course->id : null;

        $conversation = Conversation::between($user, $recipient, $courseId, $validated['subject'] ?? null);
        $this->post($conversation, $user, $validated['body']);

        return redirect()->route('messages.show', $conversation)->with('success', 'Message sent.');
    }

    public function show(Conversation $conversation)
    {
        $user = auth()->user();
        abort_unless($conversation->hasParticipant($user), 404);

        $conversation->load(['participants', 'messages.sender', 'course']);
        $conversation->markReadFor($user);

        return view('messages.show', [
            'conversation' => $conversation,
            'other' => $conversation->otherParticipant($user),
            'user' => $user,
        ]);
    }

    public function reply(Request $request, Conversation $conversation)
    {
        $user = auth()->user();
        abort_unless($conversation->hasParticipant($user), 404);

        $validated = $request->validate(['body' => 'required|string|max:10000'], ['body.required' => 'Write a reply.']);

        $this->post($conversation, $user, $validated['body']);

        return redirect()->route('messages.show', $conversation)->withFragment('latest');
    }

    /* ==================== HELPERS ==================== */

    private function post(Conversation $conversation, User $sender, string $body): Message
    {
        $message = $conversation->messages()->create(['user_id' => $sender->id, 'body' => trim($body)]);
        $conversation->update(['last_message_at' => $message->created_at]);
        $conversation->markReadFor($sender);

        // Bell + email for everyone else in the conversation.
        $recipients = $conversation->participants()->where('users.id', '!=', $sender->id)->where('is_active', true)->get();
        Notification::send($recipients, new NewMessageNotification($message->setRelation('user', $sender)->setRelation('conversation', $conversation)));

        return $message;
    }

    public function canMessage(User $from, User $to): bool
    {
        if ($from->id === $to->id || $from->organization_id !== $to->organization_id || ! $to->is_active) {
            return false;
        }

        return $this->allowedRecipients($from)->contains('id', $to->id);
    }

    /** Everyone this user may start a conversation with. */
    private function allowedRecipients(User $user): Collection
    {
        $org = User::where('organization_id', $user->organization_id)
            ->where('is_active', true)
            ->where('id', '!=', $user->id);

        if ($user->isOrgAdmin()) {
            return $org->orderBy('name')->get();
        }

        if ($user->isTeacher()) {
            $courseIds = Course::manageableBy($user)->pluck('id');
            $studentIds = Enrollment::whereIn('course_id', $courseIds)->whereIn('status', ['active', 'completed'])->pluck('user_id');

            return $org->where(fn ($q) => $q->whereIn('id', $studentIds)->orWhereIn('role', ['teacher', 'org_admin']))
                ->orderBy('name')->get();
        }

        // Student: teachers of my courses + org admins
        $courseIds = Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])->pluck('course_id');
        $teacherIds = Course::whereIn('id', $courseIds)->pluck('teacher_id');

        return $org->where(fn ($q) => $q->whereIn('id', $teacherIds)->orWhere('role', 'org_admin'))
            ->orderBy('name')->get();
    }

    private function sharesCourse(User $a, User $b, Course $course): bool
    {
        $involved = fn (User $u) => $course->isManageableBy($u)
            || Enrollment::where('course_id', $course->id)->where('user_id', $u->id)->whereIn('status', ['active', 'completed'])->exists();

        return $involved($a) && $involved($b);
    }

    /** Recipient choices grouped for the "New message" form. */
    private function recipientGroups(User $user): array
    {
        $people = $this->allowedRecipients($user);

        if ($user->isStudent()) {
            return [
                'Teachers' => $people->where('role', 'teacher')->values(),
                'Administrators' => $people->where('role', 'org_admin')->values(),
            ];
        }

        return array_filter([
            'Students' => $people->where('role', 'student')->values(),
            'Teachers' => $people->where('role', 'teacher')->values(),
            'Administrators' => $people->where('role', 'org_admin')->values(),
        ], fn ($group) => $group->isNotEmpty());
    }
}
