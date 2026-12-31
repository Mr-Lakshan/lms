<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use App\Services\ReportExporter;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public const TABS = [
        'overview' => 'Overview',
        'users' => 'Users',
        'courses' => 'Courses',
        'enrollments' => 'Enrollments',
        'revenue' => 'Revenue',
    ];

    public function index(Request $request, AnalyticsService $analytics, string $tab = 'overview')
    {
        abort_unless(array_key_exists($tab, self::TABS), 404);

        $organization = $request->user()->organization;
        $analytics->forRequest($organization, $request);

        // Phase 14.2: cached per organization, tab and date range; refreshed automatically when the data changes.
        $range = $analytics->range();
        $key = 'analytics.' . $tab . '.' . md5(json_encode([(string) $range['from'], (string) $range['to'], $request->input('sort'), config('app.timezone')]));
        $data = \App\Support\OrgCache::remember($organization->id, $key, fn () => match ($tab) {
            'users' => $analytics->users(),
            'courses' => $analytics->courses((string) $request->input('sort', 'enrollments')),
            'enrollments' => $analytics->enrollmentsReport(),
            'revenue' => $analytics->revenue(),
            default => $analytics->overview(),
        }, 300);

        return view('orgadmin.analytics.' . $tab, [
            'tab' => $tab,
            'tabs' => self::TABS,
            'range' => $analytics->range(),
            'ranges' => AnalyticsService::RANGES,
            'data' => $data,
            'currency' => config('lms.currency_symbol', '$'),
            'organization' => $organization,
        ]);
    }

    public function export(Request $request, AnalyticsService $analytics, ReportExporter $exporter, string $tab)
    {
        abort_unless(array_key_exists($tab, self::TABS), 404);

        $organization = $request->user()->organization;
        $analytics->forRequest($organization, $request);
        $range = $analytics->range();
        $format = ReportExporter::format((string) $request->input('format', 'csv'));

        $name = $organization->name . ' ' . $tab . ' ' . $range['from']->format('Ymd') . '-' . $range['to']->format('Ymd');

        // CSV keeps the single-table layout; Excel and PDF get the full report.
        $csv = $format === 'csv' ? $analytics->csv($tab) : null;
        $document = $format === 'csv' ? [] : $analytics->document($tab, config('lms.currency_symbol', '$'));

        return $exporter->download($document, $format, $name, $csv);
    }
}
