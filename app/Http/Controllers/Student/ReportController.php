<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Services\ReportExporter;
use App\Services\StudentReportService;
use Illuminate\Http\Request;

/** The student's own learning report ("My Progress"). */
class ReportController extends Controller
{
    public function index(Request $request, StudentReportService $reports)
    {
        return view('student.reports.index', [
            'data' => $reports->for($request->user())->report(),
            'student' => $request->user(),
        ]);
    }

    public function export(Request $request, StudentReportService $reports, ReportExporter $exporter)
    {
        $format = ReportExporter::format((string) $request->input('format', 'pdf'));
        $format = $format === 'csv' ? 'xlsx' : $format; // multi-table report: Excel or PDF

        return $exporter->download(
            $reports->for($request->user())->document(),
            $format,
            'learning-report-' . $request->user()->name . '-' . now()->format('Ymd'),
        );
    }
}
