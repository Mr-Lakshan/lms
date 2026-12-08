<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\ReportExporter;
use App\Services\StudentReportService;
use App\Services\TeacherReportService;
use Illuminate\Http\Request;

/**
 * Course reports for teachers (own courses) and org admins (all courses).
 */
class ReportController extends Controller
{
    public function index(Request $request)
    {
        return view('orgadmin.reports.index', [
            'courses' => TeacherReportService::courseList($request->user()),
        ]);
    }

    public function course(Request $request, Course $course, TeacherReportService $reports)
    {
        $this->authorizeCourse($course);
        $reports->forCourse($course, $request);

        return view('orgadmin.reports.course', [
            'course' => $course->load('teacher:id,name'),
            'data' => $reports->performance(),
            'range' => $reports->range(),
            'ranges' => AnalyticsService::RANGES,
        ]);
    }

    public function students(Request $request, Course $course, TeacherReportService $reports)
    {
        $this->authorizeCourse($course);
        $reports->forCourse($course, $request);

        return view('orgadmin.reports.students', [
            'course' => $course,
            'data' => $reports->studentProgress(
                (string) $request->input('filter', 'all'),
                (string) $request->input('sort', 'name'),
                $request->filled('q') ? (string) $request->input('q') : null,
            ),
            'filters' => TeacherReportService::STUDENT_FILTERS,
            'sorts' => TeacherReportService::STUDENT_SORTS,
        ]);
    }

    public function export(Request $request, Course $course, string $type, TeacherReportService $reports, ReportExporter $exporter)
    {
        $this->authorizeCourse($course);
        $reports->forCourse($course, $request);
        $format = ReportExporter::format((string) $request->input('format', 'csv'));
        [$filter, $sort, $q] = [(string) $request->input('filter', 'all'), (string) $request->input('sort', 'name'), $request->input('q')];

        $name = $course->title . ' ' . ($type === 'students' ? 'student progress' : 'course report') . ' ' . now()->format('Ymd');

        if ($format === 'csv') {
            $csv = $type === 'students' ? $reports->studentsCsv($filter, $sort, $q) : $reports->courseCsv();

            return $exporter->download([], 'csv', $name, $csv);
        }

        $document = $type === 'students' ? $reports->studentsDocument($filter, $sort, $q) : $reports->courseDocument();

        return $exporter->download($document, $format, $name);
    }

    /** One student's report across the viewer's courses (teacher: own courses, admin: all). */
    public function student(Request $request, User $user, StudentReportService $reports)
    {
        abort_unless(StudentReportService::canView($request->user(), $user), 404);

        return view('orgadmin.reports.student', [
            'data' => $reports->for($user, $request->user())->report(),
            'student' => $user,
        ]);
    }

    public function studentExport(Request $request, User $user, StudentReportService $reports, ReportExporter $exporter)
    {
        abort_unless(StudentReportService::canView($request->user(), $user), 404);
        $format = ReportExporter::format((string) $request->input('format', 'pdf'));

        return $exporter->download(
            $reports->for($user, $request->user())->document(),
            $format === 'csv' ? 'xlsx' : $format,
            'learning-report-' . $user->name . '-' . now()->format('Ymd'),
        );
    }

    private function authorizeCourse(Course $course): void
    {
        abort_unless($course->isManageableBy(auth()->user()), 403, 'Unauthorized action.');
    }
}
