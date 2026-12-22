<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Models\LiveClassAttendance;
use App\Services\LiveClassService;
use Illuminate\Http\Request;

/** Live classes for students: upcoming and past sessions of their courses, join, recordings. */
class LiveClassController extends Controller
{
    public function __construct(private LiveClassService $service)
    {
    }

    private function courseIds(Request $request)
    {
        return Course::whereIn('id', Enrollment::where('user_id', $request->user()->id)->whereIn('status', ['active', 'completed'])->select('course_id'))
            ->where('organization_id', $request->user()->organization_id)
            ->where('status', '!=', 'draft')->pluck('id');
    }

    private function authorizeClass(Request $request, LiveClass $class): void
    {
        abort_unless($this->courseIds($request)->contains($class->course_id), 403);
    }

    public function index(Request $request)
    {
        $ids = $this->courseIds($request);
        $base = LiveClass::whereIn('course_id', $ids)->with('course:id,title');

        $upcoming = (clone $base)->upcoming()->orderBy('starts_at')->get()->reject->hasEnded()->values();
        $past = (clone $base)->where(fn ($q) => $q->whereNotNull('cancelled_at')->orWhere('starts_at', '<', now()))
            ->latest('starts_at')->paginate(15)->withQueryString();
        $past->setCollection($past->getCollection()->filter(fn ($c) => $c->isCancelled() || $c->hasEnded())->values());

        $mine = LiveClassAttendance::where('user_id', $request->user()->id)
            ->whereIn('live_class_id', $past->getCollection()->pluck('id'))->pluck('status', 'live_class_id');

        return view('student.live-classes.index', compact('upcoming', 'past', 'mine'));
    }

    public function show(Request $request, LiveClass $liveClass)
    {
        $this->authorizeClass($request, $liveClass);

        return view('student.live-classes.show', [
            'class' => $liveClass->load('course', 'creator'),
            'attendance' => LiveClassAttendance::where('live_class_id', $liveClass->id)->where('user_id', $request->user()->id)->first(),
        ]);
    }

    /** Record attendance, then open the meeting. */
    public function join(Request $request, LiveClass $liveClass)
    {
        $this->authorizeClass($request, $liveClass);

        if (! $liveClass->canJoinNow()) {
            return redirect()->route('student.live-classes.show', $liveClass)->with('error', match ($liveClass->state()) {
                'cancelled' => 'This class was cancelled.',
                'ended' => 'This class has ended.',
                default => 'You can join from ' . LiveClass::JOIN_EARLY_MINUTES . ' minutes before the start.',
            });
        }

        $this->service->recordJoin($liveClass, $request->user());

        return redirect()->away($liveClass->join_url);
    }

    /** "Add to calendar" (.ics) for students and staff. */
    public function calendar(Request $request, LiveClass $liveClass)
    {
        $user = $request->user();
        $allowed = $user->role === 'student'
            ? $this->courseIds($request)->contains($liveClass->course_id)
            : $liveClass->course->isManageableBy($user);
        abort_unless($allowed, 403);

        return response($this->service->ics($liveClass->load('course')), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="live-class-' . $liveClass->id . '.ics"',
        ]);
    }
}
