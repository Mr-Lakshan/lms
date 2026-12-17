{{-- Assignment brief shown in the lesson preview and the student player. Needs $assignment (nullable). --}}
@if(! $assignment)
    <div class="p-8 text-center text-gray-500 bg-gray-50 rounded-lg">This assignment hasn't been set up yet.</div>
@else
    @php
        $fmt = fn ($d) => \App\Support\Regional::format($d, 'D, M j, Y \a\t g:i A');
    @endphp
    <div class="rounded-xl border border-teal-100 bg-teal-50/60 p-6 space-y-5">
        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
            <div>
                <dt class="text-gray-500">Due</dt>
                <dd class="font-semibold {{ $assignment->isPastDue() ? 'text-red-700' : 'text-gray-900' }}">{{ $assignment->due_at ? \App\Support\Regional::format($assignment->due_at, 'M j, g:i A') : 'No deadline' }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">Marks</dt>
                <dd class="font-semibold text-gray-900">{{ $assignment->max_marks }}@if($assignment->pass_marks !== null) <span class="font-normal text-gray-500">· pass {{ $assignment->pass_marks }}</span>@endif</dd>
            </div>
            <div>
                <dt class="text-gray-500">Hand in</dt>
                <dd class="font-semibold text-gray-900">{{ $assignment->submission_type_label }}</dd>
            </div>
            <div>
                <dt class="text-gray-500">Late work</dt>
                <dd class="font-semibold text-gray-900">
                    @if(! $assignment->due_at) —
                    @elseif(! $assignment->allow_late) Not accepted
                    @else
                        Accepted{{ $assignment->late_penalty_percent ? ' · −' . $assignment->late_penalty_percent . '%' : '' }}
                    @endif
                </dd>
            </div>
        </dl>

        @if($assignment->due_at && $assignment->allow_late && $assignment->late_until)
            <p class="text-xs text-gray-600">Late submissions are accepted until {{ $fmt($assignment->late_until) }}.</p>
        @endif

        @if($assignment->instructions)
            <div class="text-gray-800 leading-relaxed">{!! $assignment->instructions_html !!}</div>
        @endif

        @if($assignment->resource_path)
            <a href="{{ $assignment->resource_url }}" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-teal-200 rounded-lg text-sm font-medium text-teal-800 hover:bg-teal-50">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                {{ $assignment->resource_name }}
            </a>
        @endif
    </div>
@endif
