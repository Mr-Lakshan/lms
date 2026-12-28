@extends($super ? 'layouts.superadmin' : 'layouts.orgadmin')

@section('title', 'Activity log')

@section('content')
@php
    $field = 'block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $groupColors = ['auth' => 'bg-blue-100 text-blue-800', 'security' => 'bg-violet-100 text-violet-800', 'users' => 'bg-emerald-100 text-emerald-800',
        'courses' => 'bg-amber-100 text-amber-800', 'grading' => 'bg-cyan-100 text-cyan-800', 'payments' => 'bg-pink-100 text-pink-800', 'settings' => 'bg-gray-100 text-gray-700'];
    $warn = ['auth.login_failed', 'auth.lockout', 'security.2fa_failed', 'security.2fa_disabled', 'security.2fa_reset'];
    $exportUrl = route($super ? 'superadmin.activity.export' : 'admin.activity.export', request()->query());
@endphp
<div class="max-w-7xl mx-auto">
    @unless($super) @include('orgadmin.gamification._tabs') @endunless

    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Activity log</h2>
            <p class="mt-2 text-sm text-gray-600">Sign-ins and important changes{{ $super ? ' across all organizations' : ' in your organization' }}. Kept for {{ $retentionDays }} days.</p>
        </div>
        <a href="{{ $exportUrl }}" class="inline-flex items-center px-4 py-2 bg-white border border-gray-300 rounded-lg text-sm font-medium text-gray-700 hover:bg-gray-50">Download CSV</a>
    </div>

    <form method="GET" class="bg-white rounded-lg shadow-sm border border-gray-200 p-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-{{ $super ? 6 : 5 }} items-end">
        <div class="lg:col-span-2">
            <label for="q" class="block text-xs font-medium text-gray-500 mb-1">Search</label>
            <input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}" placeholder="Name, email, IP or text" class="{{ $field }}">
        </div>
        <div>
            <label for="group" class="block text-xs font-medium text-gray-500 mb-1">Type</label>
            <select id="group" name="group" class="{{ $field }}">
                <option value="">All</option>
                @foreach(\App\Support\ActivityLog::GROUPS as $key => $label)<option value="{{ $key }}" @selected(($filters['group'] ?? '') === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        @if($super)
        <div>
            <label for="organization" class="block text-xs font-medium text-gray-500 mb-1">Organization</label>
            <select id="organization" name="organization" class="{{ $field }}">
                <option value="">All</option>
                @foreach($organizations as $o)<option value="{{ $o->id }}" @selected((string) ($filters['organization'] ?? '') === (string) $o->id)>{{ $o->name }}</option>@endforeach
            </select>
        </div>
        @endif
        <div class="grid grid-cols-2 gap-2">
            <div><label for="from" class="block text-xs font-medium text-gray-500 mb-1">From</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}" class="{{ $field }}"></div>
            <div><label for="to" class="block text-xs font-medium text-gray-500 mb-1">To</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}" class="{{ $field }}"></div>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700">Filter</button>
            @if(array_filter($filters))<a href="{{ url()->current() }}" class="px-3 py-2 text-sm text-gray-600 hover:text-gray-900">Clear</a>@endif
        </div>
    </form>

    <div class="mt-6 bg-white rounded-lg shadow-sm border border-gray-200 overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase">
                <tr>
                    <th class="px-4 py-3">When</th>
                    @if($super)<th class="px-4 py-3">Organization</th>@endif
                    <th class="px-4 py-3">Who</th>
                    <th class="px-4 py-3">What</th>
                    <th class="px-4 py-3">IP address</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($logs as $log)
                <tr class="{{ in_array($log->action, $warn, true) ? 'bg-red-50/40' : '' }}">
                    <td class="px-4 py-3 whitespace-nowrap text-gray-600" title="@datetime($log->created_at)">@datetime($log->created_at)</td>
                    @if($super)<td class="px-4 py-3 text-gray-700">{{ $log->organization?->name ?? '—' }}</td>@endif
                    <td class="px-4 py-3">
                        @if($log->user)
                            <span class="font-medium text-gray-900">{{ $log->user->name }}</span>
                            <span class="block text-xs text-gray-500">{{ $log->user->email }}</span>
                        @else
                            <span class="text-gray-400">—</span>
                        @endif
                    </td>
                    <td class="px-4 py-3">
                        <span class="inline-block px-2 py-0.5 rounded-full text-xs font-medium {{ $groupColors[$log->group()] ?? 'bg-gray-100 text-gray-700' }}">{{ $log->label() }}</span>
                        <span class="block mt-1 text-gray-700">{{ $log->description }}</span>
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap text-gray-500" title="{{ $log->user_agent }}">{{ $log->ip ?? '—' }}</td>
                </tr>
                @empty
                <tr><td colspan="{{ $super ? 5 : 4 }}" class="px-4 py-10 text-center text-gray-500">Nothing logged{{ array_filter($filters) ? ' for these filters' : ' yet' }}.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $logs->links() }}</div>
</div>
@endsection
