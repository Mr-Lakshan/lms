<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\User;
use App\Notifications\ForumReplyNotification;
use App\Notifications\ForumTopicNotification;
use App\Services\ForumAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Course discussion forums, shared by students and course staff.
 * Rules for who may do what live in ForumAccess.
 */
class ForumController extends Controller
{
    /** Every discussion the user can open, one card per course. */
    public function overview(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'student') {
            $courseIds = Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])->pluck('course_id');
            $courses = Course::whereIn('id', $courseIds)
                ->where('organization_id', $user->organization_id)
                ->where('status', '!=', 'draft')
                ->where('forum_enabled', true);
        } else {
            $courses = Course::manageableBy($user);
        }

        $courses = $courses->withCount([
                'forumTopics as topics_count' => fn ($q) => $q->where('is_hidden', false),
                'forumTopics as unanswered_count' => fn ($q) => $q->where('is_hidden', false)->where('replies_count', 0),
            ])
            ->withMax(['forumTopics as last_activity_at' => fn ($q) => $q->where('is_hidden', false)], 'last_activity_at')
            ->orderByRaw('last_activity_at IS NULL')
            ->orderByDesc('last_activity_at')
            ->orderBy('title')
            ->get();

        $recent = ForumTopic::whereIn('course_id', $courses->where('forum_enabled', true)->pluck('id'))
            ->where('is_hidden', false)
            ->with(['course:id,title', 'author:id,name', 'lastPoster:id,name'])
            ->latest('last_activity_at')
            ->limit(8)
            ->get();

        return view('forum.overview', [
            'courses' => $courses,
            'recent' => $recent,
            'isStaff' => $user->role !== 'student',
        ]);
    }

    /** Topic list of one course. */
    public function index(Request $request, Course $course)
    {
        $user = $request->user();
        abort_unless(ForumAccess::canView($user, $course), 403);
        $moderator = ForumAccess::canModerate($user, $course);

        $filter = in_array($request->query('filter'), ['unanswered', 'solved', 'mine'], true) ? $request->query('filter') : 'all';
        $search = trim((string) $request->query('q', ''));

        $topics = $course->forumTopics()
            ->visibleFor($moderator)
            ->with(['author:id,name,role', 'lastPoster:id,name'])
            ->when($filter === 'unanswered', fn ($q) => $q->where('replies_count', 0))
            ->when($filter === 'solved', fn ($q) => $q->whereNotNull('answer_post_id'))
            ->when($filter === 'mine', fn ($q) => $q->where(fn ($w) => $w
                ->where('user_id', $user->id)
                ->orWhereIn('id', ForumPost::where('user_id', $user->id)->select('topic_id'))))
            ->when($search !== '', function ($q) use ($search, $moderator) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)
                    ->orWhere('body', 'like', $like)
                    ->orWhereIn('id', ForumPost::where('body', 'like', $like)
                        ->when(! $moderator, fn ($p) => $p->where('is_hidden', false))
                        ->select('topic_id')));
            })
            ->orderByDesc('is_pinned')
            ->orderByDesc('last_activity_at')
            ->paginate(20)
            ->withQueryString();

        return view('forum.index', compact('course', 'topics', 'filter', 'search', 'moderator'));
    }

    public function create(Request $request, Course $course)
    {
        abort_unless(ForumAccess::canView($request->user(), $course) && $course->forum_enabled, 403);

        return view('forum.create', compact('course'));
    }

    public function store(Request $request, Course $course)
    {
        $user = $request->user();
        abort_unless(ForumAccess::canView($user, $course) && $course->forum_enabled, 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'body' => ['required', 'string', 'min:2', 'max:10000'],
        ]);

        $moderator = ForumAccess::canModerate($user, $course);
        $topic = $course->forumTopics()->create([
            'user_id' => $user->id,
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'is_pinned' => $moderator && $request->boolean('is_pinned'),
            'last_activity_at' => now(),
            'last_post_user_id' => $user->id,
        ]);

        app(\App\Services\GamificationService::class)->award($user, 'forum_post', $topic, $course->id);

        // Let the course teacher know a student started a discussion.
        $teacher = $course->teacher;
        if ($teacher && $teacher->is_active && $teacher->id !== $user->id) {
            $teacher->notify(new ForumTopicNotification($topic->load('course', 'author')));
        }

        return redirect()->route('forum.show', $topic)->with('success', 'Topic posted.');
    }

    public function show(Request $request, ForumTopic $topic)
    {
        $user = $request->user();
        $course = $topic->course;
        abort_unless(ForumAccess::canView($user, $course), 403);
        $moderator = ForumAccess::canModerate($user, $course);
        abort_if($topic->is_hidden && ! $moderator, 404);

        $posts = $topic->posts()
            ->when(! $moderator, fn ($q) => $q->where('is_hidden', false))
            ->with('author:id,name,role')
            ->orderBy('created_at')->orderBy('id')
            ->paginate(30);

        $answer = $topic->answer_post_id ? $topic->answer()->with('author:id,name,role')->first() : null;
        $topic->load('author:id,name,role');

        return view('forum.show', [
            'topic' => $topic,
            'course' => $course,
            'posts' => $posts,
            'answer' => $answer,
            'moderator' => $moderator,
            'canReply' => ForumAccess::canPostIn($user, $topic),
            'canEditTopic' => ForumAccess::canEditTopic($user, $topic),
            'canDeleteTopic' => ForumAccess::canDeleteTopic($user, $topic),
            'canMarkAnswer' => ForumAccess::canMarkAnswer($user, $topic),
        ]);
    }

    public function edit(Request $request, ForumTopic $topic)
    {
        abort_unless(ForumAccess::canEditTopic($request->user(), $topic), 403);

        return view('forum.create', ['course' => $topic->course, 'topic' => $topic]);
    }

    public function update(Request $request, ForumTopic $topic)
    {
        abort_unless(ForumAccess::canEditTopic($request->user(), $topic), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'body' => ['required', 'string', 'min:2', 'max:10000'],
        ]);

        $changes = ['title' => trim($data['title']), 'body' => trim($data['body'])];
        if (ForumAccess::canModerate($request->user(), $topic->course)) {
            $changes['is_pinned'] = $request->boolean('is_pinned');
        }
        $topic->fill($changes);
        if ($topic->isDirty(['title', 'body'])) {
            $topic->edited_at = now();
        }
        $topic->save();

        return redirect()->route('forum.show', $topic)->with('success', 'Topic updated.');
    }

    public function destroy(Request $request, ForumTopic $topic)
    {
        abort_unless(ForumAccess::canDeleteTopic($request->user(), $topic), 403);

        $course = $topic->course;
        $topic->delete();

        return redirect()->route('forum.index', $course)->with('success', 'Topic deleted.');
    }

    /** Post a reply. */
    public function reply(Request $request, ForumTopic $topic)
    {
        $user = $request->user();
        abort_unless(ForumAccess::canPostIn($user, $topic), 403);

        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:10000']]);

        $post = DB::transaction(function () use ($topic, $user, $data) {
            $post = $topic->posts()->create(['user_id' => $user->id, 'body' => trim($data['body'])]);
            $topic->refreshStats();

            return $post;
        });

        $this->notifyParticipants($topic, $post);
        app(\App\Services\GamificationService::class)->award($user, 'forum_post', $post, $topic->course_id);

        // Land on the page that holds the new reply.
        $page = (int) ceil($topic->posts()->when(! ForumAccess::canModerate($user, $topic->course), fn ($q) => $q->where('is_hidden', false))->count() / 30);

        return redirect()->to(route('forum.show', ['topic' => $topic, 'page' => max(1, $page)]) . '#post-' . $post->id)
            ->with('success', 'Reply posted.');
    }

    public function updatePost(Request $request, ForumPost $post)
    {
        abort_unless(ForumAccess::canEditPost($request->user(), $post), 403);

        $data = $request->validate(['body' => ['required', 'string', 'min:1', 'max:10000']]);
        $body = trim($data['body']);
        if ($body !== $post->body) {
            $post->update(['body' => $body, 'edited_at' => now()]);
        }

        return redirect()->to(route('forum.show', $post->topic_id) . '#post-' . $post->id)->with('success', 'Reply updated.');
    }

    public function destroyPost(Request $request, ForumPost $post)
    {
        abort_unless(ForumAccess::canEditPost($request->user(), $post), 403);

        $topic = $post->topic;
        $post->delete();
        $topic->refreshStats();

        return redirect()->route('forum.show', $topic)->with('success', 'Reply deleted.');
    }

    /** Mark (or unmark) the reply that answers the question. */
    public function answer(Request $request, ForumTopic $topic)
    {
        abort_unless(ForumAccess::canMarkAnswer($request->user(), $topic), 403);

        $postId = (int) $request->input('post_id');
        $post = $postId ? $topic->posts()->where('is_hidden', false)->find($postId) : null;
        abort_if($postId && ! $post, 404);
        // Students can't accept their own reply as the answer to their own question.
        abort_if($post && $post->user_id === $topic->user_id && ! ForumAccess::canModerate($request->user(), $topic->course), 422);

        $unmark = ! $post || $topic->answer_post_id === $post->id;
        $topic->forceFill(['answer_post_id' => $unmark ? null : $post->id])->saveQuietly();

        // Points for the person whose reply answered someone else's question (once per reply).
        if (! $unmark && $post->author && $post->user_id !== $topic->user_id) {
            app(\App\Services\GamificationService::class)->award($post->author, 'forum_answer', $post, $topic->course_id);
        }

        return redirect()->to(route('forum.show', $topic) . ($post ? '#post-' . $post->id : ''))
            ->with('success', $unmark ? 'Answer unmarked.' : 'Marked as the answer.');
    }

    /** Pin / lock / hide a topic. */
    public function moderateTopic(Request $request, ForumTopic $topic)
    {
        $user = $request->user();
        abort_unless(ForumAccess::canModerate($user, $topic->course), 403);

        $action = $request->validate(['action' => ['required', 'in:pin,unpin,lock,unlock,hide,unhide']])['action'];

        $topic->forceFill(match ($action) {
            'pin' => ['is_pinned' => true],
            'unpin' => ['is_pinned' => false],
            'lock' => ['is_locked' => true],
            'unlock' => ['is_locked' => false],
            'hide' => ['is_hidden' => true, 'hidden_by' => $user->id],
            'unhide' => ['is_hidden' => false, 'hidden_by' => null],
        })->saveQuietly();

        $messages = [
            'pin' => 'Topic pinned to the top.', 'unpin' => 'Topic unpinned.',
            'lock' => 'Topic locked. Students can no longer reply.', 'unlock' => 'Topic unlocked.',
            'hide' => 'Topic hidden from students.', 'unhide' => 'Topic visible to students again.',
        ];

        return redirect()->route('forum.show', $topic)->with('success', $messages[$action]);
    }

    /** Hide / unhide a reply. */
    public function moderatePost(Request $request, ForumPost $post)
    {
        $user = $request->user();
        $topic = $post->topic;
        abort_unless(ForumAccess::canModerate($user, $topic->course), 403);

        $hide = $request->validate(['action' => ['required', 'in:hide,unhide']])['action'] === 'hide';
        $post->forceFill(['is_hidden' => $hide, 'hidden_by' => $hide ? $user->id : null])->save();
        $topic->refreshStats();

        return redirect()->to(route('forum.show', $topic) . '#post-' . $post->id)
            ->with('success', $hide ? 'Reply hidden from students.' : 'Reply visible again.');
    }

    /** Turn a course's discussion on or off. */
    public function toggle(Request $request, Course $course)
    {
        abort_unless(ForumAccess::canModerate($request->user(), $course), 403);

        $course->forceFill(['forum_enabled' => ! $course->forum_enabled])->save();

        return redirect()->route('forum.index', $course)->with('success', $course->forum_enabled
            ? 'Discussion turned on. Enrolled students can post again.'
            : 'Discussion turned off. Students can no longer open it.');
    }

    /** Topic author + everyone who replied before, minus the person posting. */
    private function notifyParticipants(ForumTopic $topic, ForumPost $post): void
    {
        $ids = $topic->posts()->where('id', '!=', $post->id)->whereNotNull('user_id')->distinct()->pluck('user_id')
            ->push($topic->user_id)
            ->filter()
            ->unique()
            ->reject(fn ($id) => (int) $id === (int) $post->user_id);

        if ($ids->isEmpty()) {
            return;
        }

        $course = $topic->course;
        $recipients = User::whereIn('id', $ids)->where('is_active', true)->get()
            ->filter(fn (User $u) => ForumAccess::canView($u, $course));

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new ForumReplyNotification($post->load('author', 'topic.course')));
        }
    }
}
