<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Course;
use App\Models\User;
use App\Notifications\AnnouncementNotification;
use App\Notifications\Channels\OrganizationMailChannel;
use App\Notifications\NotificationTypes;
use App\Services\OrganizationMailer;
use Illuminate\Support\Facades\Notification;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AnnouncementController extends Controller
{
    /* ==================== STAFF: HISTORY & MANAGEMENT ==================== */

    /** Announcement history: everything this staff member can manage, with filters. */
    public function index(Request $request)
    {
        $user = $request->user();
        $courses = Course::manageableBy($user)->orderBy('title')->get(['id', 'title']);
        $status = in_array($request->input('status'), ['active', 'expired', 'all'], true) ? $request->input('status') : 'active';

        $base = $this->managedQuery($user, $courses->pluck('id'))
            ->when($request->filled('audience'), fn ($q) => $q->where('audience', $request->input('audience')))
            ->when($request->filled('course'), fn ($q) => $q->where('course_id', $request->integer('course')))
            ->when($request->filled('author'), fn ($q) => $q->where('user_id', $request->integer('author')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('title', 'like', '%' . $request->input('q') . '%')
                ->orWhere('body', 'like', '%' . $request->input('q') . '%')));

        $counts = [
            'active' => (clone $base)->active()->count(),
            'expired' => (clone $base)->expired()->count(),
            'all' => (clone $base)->count(),
        ];

        $announcements = (clone $base)
            ->when($status === 'active', fn ($q) => $q->active())
            ->when($status === 'expired', fn ($q) => $q->expired())
            ->with(['course', 'author'])
            ->withCount('reads')
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        // Read stats for the visible page only.
        $stats = $announcements->getCollection()->mapWithKeys(fn ($a) => [$a->id => $a->readStats()]);

        return view('announcements.index', [
            'announcements' => $announcements,
            'stats' => $stats,
            'counts' => $counts,
            'status' => $status,
            'courses' => $courses,
            'authors' => $user->isOrgAdmin()
                ? User::where('organization_id', $user->organization_id)->whereIn('role', ['org_admin', 'teacher'])->orderBy('name')->get(['id', 'name'])
                : collect(),
            'audiences' => $this->audiencesFor($user),
        ]);
    }

    public function create(Request $request)
    {
        $user = $request->user();

        return view('announcements.form', [
            'announcement' => new Announcement([
                'audience' => $user->isOrgAdmin() ? ($request->filled('course') ? 'course' : 'students') : 'course',
                'course_id' => $request->integer('course') ?: null,
            ]),
            'courses' => Course::manageableBy($user)->orderBy('title')->get(['id', 'title']),
            'audiences' => $this->audiencesFor($user),
        ]);
    }

    public function store(Request $request, OrganizationMailer $mailer)
    {
        $user = $request->user();
        $data = $this->validated($request, $user);

        $announcement = Announcement::create($data + [
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
        ]);
        $announcement->update(['recipients_count' => $announcement->recipients()->count()]);

        // The author has obviously read it.
        Announcement::markRead([$announcement], $user);

        $message = "Announcement posted to {$announcement->recipients_count} " . str('person')->plural($announcement->recipients_count) . '.';

        [$sent] = $this->deliver($announcement, $request->boolean('send_email'));
        if ($request->boolean('send_email')) {
            $announcement->update(['emailed_count' => $sent, 'emailed_at' => $sent ? now() : null]);
            $message .= " Emailed to {$sent}.";
        }

        return redirect()->route('admin.announcements.index', array_filter(['course' => $request->input('return_course')]))
            ->with('success', $message);
    }

    /** Staff detail: the announcement plus who has (and hasn't) read it. */
    public function show(Request $request, Announcement $announcement)
    {
        $this->authorizeManage($announcement);
        $announcement->load(['course', 'author']);

        $recipientIds = $announcement->recipients()->pluck('id');
        $reads = $announcement->reads()->whereIn('user_id', $recipientIds)->with('user:id,name,email,role')->latest('read_at')->get();
        $notRead = User::whereIn('id', $recipientIds->diff($reads->pluck('user_id')))
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'name', 'email', 'role']);

        return view('announcements.show', [
            'announcement' => $announcement,
            'stats' => $announcement->readStats(),
            'reads' => $reads,
            'notRead' => $notRead,
            'notReadTotal' => $recipientIds->count() - $reads->count(),
        ]);
    }

    public function edit(Request $request, Announcement $announcement)
    {
        $this->authorizeManage($announcement);

        return view('announcements.form', [
            'announcement' => $announcement,
            'courses' => Course::manageableBy($request->user())->orderBy('title')->get(['id', 'title']),
            'audiences' => $this->audiencesFor($request->user()),
        ]);
    }

    public function update(Request $request, Announcement $announcement, OrganizationMailer $mailer)
    {
        $this->authorizeManage($announcement);
        $data = $this->validated($request, $request->user());

        $announcement->update($data);
        $announcement->update(['recipients_count' => $announcement->recipients()->count()]);

        $message = 'Announcement updated.';
        if ($request->boolean('send_email')) {
            // Re-send by email only (no second bell notification).
            $sent = 0;
            $announcement->loadMissing('course', 'author', 'organization');
            $announcement->recipients()->where('id', '!=', auth()->id())->orderBy('id')->chunk(200, function ($recipients) use ($announcement, &$sent) {
                $wanting = $recipients->filter(fn ($u) => NotificationTypes::wants($u, 'announcement', 'mail'));
                foreach ($wanting as $u) {
                    app(OrganizationMailChannel::class)->send($u, new AnnouncementNotification($announcement, true));
                }
                $sent += $wanting->count();
            });
            $announcement->update(['emailed_count' => $announcement->emailed_count + $sent, 'emailed_at' => $sent ? now() : $announcement->emailed_at]);
            $message .= " Emailed to {$sent}.";
        }

        return redirect()->route('admin.announcements.show', $announcement)->with('success', $message);
    }

    /** End an announcement now (moves it to history) or bring it back. */
    public function expire(Announcement $announcement)
    {
        $this->authorizeManage($announcement);

        $announcement->update(['expires_at' => $announcement->isExpired() ? null : now()]);

        return back()->with('success', $announcement->isExpired() ? 'Announcement ended. It is now in the history.' : 'Announcement is active again.');
    }

    public function destroy(Announcement $announcement)
    {
        $this->authorizeManage($announcement);
        $announcement->delete();

        return redirect()->route('admin.announcements.index')->with('success', 'Announcement deleted.');
    }

    /* ==================== EVERYONE: INBOX ==================== */

    /** Announcements for me (any role). Opening the page marks the shown ones as read. */
    public function inbox(Request $request)
    {
        $user = $request->user();
        $showPast = $request->boolean('past');

        $announcements = Announcement::addressedTo($user)
            ->when(! $showPast, fn ($q) => $q->active(), fn ($q) => $q->expired())
            ->with(['course', 'author', 'organization', 'reads' => fn ($r) => $r->where('user_id', $user->id)])
            ->ordered()
            ->paginate(15)
            ->withQueryString();

        // Remember which were new before marking them read, so the page can highlight them.
        $unreadIds = $announcements->getCollection()->reject(fn ($a) => $a->reads->isNotEmpty())->pluck('id')->all();
        Announcement::markRead($announcements->getCollection(), $user);

        return view('announcements.inbox', [
            'announcements' => $announcements,
            'unreadIds' => $unreadIds,
            'showPast' => $showPast,
            'pastCount' => Announcement::addressedTo($user)->expired()->count(),
        ]);
    }

    /** Old route name for students. */
    public function forStudent(Request $request)
    {
        return $this->inbox($request);
    }

    /* ==================== HELPERS ==================== */

    private function managedQuery(User $user, $courseIds)
    {
        return Announcement::where('organization_id', $user->organization_id)
            ->when(! $user->isOrgAdmin(), fn ($q) => $q->where(fn ($w) => $w
                ->where('user_id', $user->id)
                ->orWhere(fn ($c) => $c->where('audience', 'course')->whereIn('course_id', $courseIds))));
    }

    /** Teachers post to their own courses; admins can target any audience. */
    private function audiencesFor(User $user): array
    {
        return $user->isOrgAdmin()
            ? Announcement::AUDIENCES
            : ['course' => Announcement::AUDIENCES['course']];
    }

    private function validated(Request $request, User $user): array
    {
        $manageable = Course::manageableBy($user)->pluck('id')->all();

        // Older forms only sent course_id: infer the audience from it.
        $audience = $request->input('audience')
            ?: ($request->filled('course_id') || ! $user->isOrgAdmin() ? 'course' : 'students');
        $request->merge(['audience' => $audience]);

        \App\Support\Regional::convertRequestInputs($request, ['expires_at']);
        $validated = $request->validate([
            'audience' => ['required', Rule::in(array_keys($this->audiencesFor($user)))],
            'course_id' => ['nullable', 'required_if:audience,course', 'integer', Rule::in($manageable)],
            'title' => 'required|string|max:255',
            'body' => 'required|string|max:10000',
            'is_pinned' => 'nullable|boolean',
            'expires_at' => 'nullable|date|after:now',
            'send_email' => 'nullable|boolean',
        ], [
            'audience.in' => 'Teachers can post to their own courses only.',
            'course_id.required_if' => 'Choose the course this announcement is for.',
            'course_id.in' => 'You can only post to your own courses.',
            'expires_at.after' => 'The end date must be in the future.',
        ]);

        return [
            'audience' => $validated['audience'],
            'course_id' => $validated['audience'] === 'course' ? (int) $validated['course_id'] : null,
            'title' => $validated['title'],
            'body' => $validated['body'],
            'is_pinned' => $request->boolean('is_pinned'),
            'expires_at' => $validated['expires_at'] ?? null,
        ];
    }

    private function authorizeManage(Announcement $announcement): void
    {
        $user = auth()->user();
        abort_unless($announcement->organization_id === $user->organization_id, 404);
        abort_unless($announcement->isManageableBy($user), 403);
    }

    /**
     * In-app notification for every recipient; email too when asked
     * (only to people who haven't turned announcement emails off).
     *
     * @return array{0:int,1:int} emailed, 0
     */
    private function deliver(Announcement $announcement, bool $email): array
    {
        $announcement->loadMissing('course', 'author', 'organization');
        $emailed = 0;

        $announcement->recipients()->where('id', '!=', auth()->id())->orderBy('id')->chunk(200, function ($recipients) use ($announcement, $email, &$emailed) {
            Notification::send($recipients, new AnnouncementNotification($announcement, $email));
            if ($email) {
                $emailed += $recipients->filter(fn ($u) => NotificationTypes::wants($u, 'announcement', 'mail'))->count();
            }
        });

        return [$emailed, 0];
    }
}
