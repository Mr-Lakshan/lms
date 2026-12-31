<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\LiveClass;
use App\Models\LiveClassAttendance;
use App\Services\LiveClassService;
use App\Support\Regional;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Live classes for staff: teachers manage their own courses' classes, admins every class. */
class LiveClassController extends Controller
{
    public function __construct(private LiveClassService $service)
    {
    }

    private function authorizeClass(LiveClass $class): void
    {
        abort_unless($class->course && $class->course->isManageableBy(auth()->user()), 403);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $courses = Course::manageableBy($user)->orderBy('title')->get(['id', 'title']);
        $tab = in_array($request->query('tab'), ['upcoming', 'past', 'cancelled'], true) ? $request->query('tab') : 'upcoming';
        $courseId = $courses->contains('id', (int) $request->query('course')) ? (int) $request->query('course') : null;

        $query = LiveClass::whereIn('course_id', $courses->pluck('id'))
            ->when($courseId, fn ($q) => $q->where('course_id', $courseId))
            ->with(['course:id,title', 'creator:id,name'])
            ->withCount(['attendances as attended_count' => fn ($q) => $q->whereIn('status', ['present', 'late'])]);

        $classes = match ($tab) {
            'cancelled' => $query->whereNotNull('cancelled_at')->latest('starts_at')->paginate(20),
            'past' => $query->whereNull('cancelled_at')->where('starts_at', '<', now())->latest('starts_at')->paginate(20),
            default => $query->whereNull('cancelled_at')->where('starts_at', '>=', now()->subHours(8))->orderBy('starts_at')->paginate(20),
        };
        if ($tab === 'upcoming') {
            // Drop sessions that already ended (the 8-hour window is only a rough cut).
            $classes->setCollection($classes->getCollection()->reject->hasEnded()->values());
        }

        return view('orgadmin.live-classes.index', [
            'classes' => $classes->withQueryString(),
            'courses' => $courses,
            'tab' => $tab,
            'courseId' => $courseId,
        ]);
    }

    public function create(Request $request)
    {
        $courses = Course::manageableBy($request->user())->orderBy('title')->get(['id', 'title']);
        abort_if($courses->isEmpty(), 403, 'You have no courses to schedule a class for.');

        $class = new LiveClass([
            'course_id' => (int) $request->query('course') ?: null,
            'duration_minutes' => 60,
            'starts_at' => now()->addDay()->setTime(10, 0),
        ]);

        return view('orgadmin.live-classes.form', compact('class', 'courses'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $class = $this->service->create($data, $request->user());

        return redirect()->route('admin.live-classes.show', $class)
            ->with('success', 'Live class scheduled. Enrolled students have been notified.');
    }

    public function show(LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);
        $liveClass->load('course', 'creator');

        return view('orgadmin.live-classes.show', [
            'class' => $liveClass,
            'roster' => $this->service->roster($liveClass),
            'summary' => $this->service->summary($liveClass),
        ]);
    }

    public function edit(Request $request, LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);

        return view('orgadmin.live-classes.form', [
            'class' => $liveClass,
            'courses' => Course::manageableBy($request->user())->orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function update(Request $request, LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);
        $this->service->update($liveClass, $this->validated($request, $liveClass));

        return redirect()->route('admin.live-classes.show', $liveClass)->with('success', 'Live class updated.');
    }

    public function cancel(LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);
        $liveClass->isCancelled() ? $this->service->restore($liveClass) : $this->service->cancel($liveClass);

        return redirect()->route('admin.live-classes.show', $liveClass)->with('success', $liveClass->isCancelled()
            ? 'Class cancelled. Students have been told.'
            : 'Class is back on. Students have been told.');
    }

    public function destroy(LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);
        $this->service->removeRecording($liveClass);
        $liveClass->delete();

        return redirect()->route('admin.live-classes.index')->with('success', 'Live class deleted.');
    }

    /* ---------------- Attendance ---------------- */

    public function updateAttendance(Request $request, LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);
        $data = $request->validate([
            'status' => ['array'],
            'status.*' => ['nullable', Rule::in(array_keys(LiveClassAttendance::STATUSES))],
            'note' => ['array'],
            'note.*' => ['nullable', 'string', 'max:255'],
        ]);

        $changed = $this->service->mark($liveClass, $data['status'] ?? [], $request->user(), $data['note'] ?? []);

        return redirect()->to(route('admin.live-classes.show', $liveClass) . '#attendance')
            ->with('success', $changed ? "Attendance saved ({$changed} changed)." : 'No changes.');
    }

    public function markRestAbsent(Request $request, LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);
        $n = $this->service->markRestAbsent($liveClass, $request->user());

        return redirect()->to(route('admin.live-classes.show', $liveClass) . '#attendance')
            ->with('success', $n ? "Marked {$n} " . str('student')->plural($n) . ' absent.' : 'Everyone is already marked.');
    }

    public function exportAttendance(LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);
        $roster = $this->service->roster($liveClass);
        $name = 'attendance-' . str($liveClass->title)->slug() . '-' . $liveClass->starts_at->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($roster, $liveClass) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel: UTF-8
            $safe = fn (array $row) => array_map([\App\Services\ReportExporter::class, 'safeText'], $row); // Phase 15: no spreadsheet formulas
            fputcsv($out, $safe(['Class', $liveClass->title]));
            fputcsv($out, $safe(['Course', $liveClass->course->title]));
            fputcsv($out, ['Date', Regional::datetime($liveClass->starts_at)]);
            fputcsv($out, []);
            fputcsv($out, ['Student', 'Email', 'Status', 'Joined at', 'Joins', 'Note']);
            foreach ($roster as $r) {
                $a = $r['attendance'];
                fputcsv($out, $safe([
                    $r['student']->name, $r['student']->email,
                    $a?->status ? LiveClassAttendance::STATUSES[$a->status] : 'Not marked',
                    $a?->joined_at ? Regional::datetime($a->joined_at) : '',
                    $a?->join_count ?? 0, $a?->note ?? '',
                ]));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /* ---------------- Recording ---------------- */

    public function storeRecording(Request $request, LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);
        $data = $request->validate([
            'recording_file' => ['nullable', 'required_without:recording_url', 'file', 'mimes:mp4,mov,webm,mkv,avi,m4a,mp3', 'max:' . (int) config('lms.uploads.max_kb.video')],
            'recording_url' => ['nullable', 'required_without:recording_file', 'url:https,http', 'max:1000'],
        ], [
            'recording_file.required_without' => 'Upload a video or paste a recording link.',
            'recording_url.required_without' => 'Upload a video or paste a recording link.',
        ]);

        $this->service->attachRecording($liveClass, $request->file('recording_file'), $data['recording_url'] ?? null);

        return redirect()->to(route('admin.live-classes.show', $liveClass) . '#recording')->with('success', 'Recording saved. Students can watch it now.');
    }

    public function destroyRecording(LiveClass $liveClass)
    {
        $this->authorizeClass($liveClass);
        $this->service->removeRecording($liveClass);

        return redirect()->to(route('admin.live-classes.show', $liveClass) . '#recording')->with('success', 'Recording removed.');
    }

    private function validated(Request $request, ?LiveClass $class = null): array
    {
        Regional::convertRequestInputs($request, ['starts_at']);
        $courseIds = Course::manageableBy($request->user())->pluck('id')->all();

        $data = $request->validate([
            'course_id' => ['required', Rule::in($courseIds)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'join_url' => ['required', 'url:https,http', 'max:1000'],
            'meeting_code' => ['nullable', 'string', 'max:100'],
            'starts_at' => array_filter(['required', 'date', $class ? null : 'after:' . now()->subHour()->format('Y-m-d H:i:s')]),
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'],
        ], [
            'course_id.in' => 'Choose one of your courses.',
            'starts_at.after' => 'The start time is in the past.',
            'join_url.url' => 'Paste the full meeting link, starting with https://',
        ]);
        $data['course_id'] = (int) $data['course_id'];

        return $data;
    }
}
