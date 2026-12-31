<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Support\ActivityLog as Log;
use App\Support\Regional;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Activity log: org admins see their organization, the super admin sees everything (Phase 14.1). */
class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $super = $request->user()->isSuperAdmin();
        $logs = $this->query($request)->with('user:id,name,email,role', 'organization:id,name')->latest('id')->paginate(50)->withQueryString();

        return view('activity.index', [
            'logs' => $logs,
            'super' => $super,
            'organizations' => $super ? Organization::orderBy('name')->get(['id', 'name']) : collect(),
            'filters' => $request->only(['q', 'group', 'from', 'to', 'organization']),
            'retentionDays' => (int) app(\App\Services\PlatformSettings::class)->get('activity_log_days', 365),
        ]);
    }

    public function export(Request $request)
    {
        $rows = $this->query($request)->with('user:id,name,email', 'organization:id,name')->latest('id')->limit(20000)->get();
        $super = $request->user()->isSuperAdmin();

        return response()->streamDownload(function () use ($rows, $super) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_filter(['Time', $super ? 'Organization' : null, 'User', 'Email', 'Action', 'Details', 'IP address']));
            foreach ($rows as $log) {
                // Phase 15: values starting with = + - @ can't run as spreadsheet formulas.
                fputcsv($out, array_map([\App\Services\ReportExporter::class, 'safeText'], array_values(array_filter([
                    Regional::datetime($log->created_at), $super ? ($log->organization?->name ?? '—') : null,
                    $log->user?->name ?? '—', $log->user?->email ?? '', $log->label(), $log->description, $log->ip,
                ], fn ($v) => $v !== null))));
            }
            fclose($out);
        }, 'activity-log-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function query(Request $request): Builder
    {
        $user = $request->user();
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'group' => ['nullable', 'in:' . implode(',', array_keys(Log::GROUPS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'organization' => ['nullable', 'integer'],
        ]);

        $actions = $request->filled('group')
            ? array_keys(array_filter(Log::ACTIONS, fn ($a) => $a[0] === $request->group))
            : null;

        return ActivityLog::query()
            ->when(! $user->isSuperAdmin(), fn ($q) => $q->where('organization_id', $user->organization_id))
            ->when($user->isSuperAdmin() && $request->filled('organization'), fn ($q) => $q->where('organization_id', $request->integer('organization')))
            ->when($actions !== null, fn ($q) => $q->whereIn('action', $actions))
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', Regional::parseInput($request->from . ' 00:00')))
            ->when($request->filled('to'), fn ($q) => $q->where('created_at', '<=', Regional::parseInput($request->to . ' 23:59')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->q) . '%';
                $q->where(fn ($w) => $w->where('description', 'like', $term)->orWhere('ip', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term)));
            });
    }
}
