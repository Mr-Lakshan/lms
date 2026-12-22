@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', $class->title)

@section('content')
@php
    use App\Models\LiveClassAttendance;
    $btn = 'px-3 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50';
    $field = 'block w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
@endphp
<div class="max-w-6xl mx-auto space-y-6">
    <nav class="text-sm text-gray-500"><a href="{{ route('admin.live-classes.index') }}" class="hover:text-primary-600">Live classes</a> / <span class="text-gray-700">{{ $class->course->title }}</span></nav>

    {{-- Details --}}
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div class="flex flex-col lg:flex-row lg:items-start lg:justify-between gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-2xl font-bold text-gray-900">{{ $class->title }}</h2>
                    @include('partials.live-class-state', ['class' => $class])
                </div>
                <p class="mt-1 text-gray-600">{{ $class->course->title }}</p>
                <p class="mt-3 text-sm text-gray-800"><strong>@datetime($class->starts_at)</strong> · {{ $class->duration_minutes }} minutes · {{ $class->platformName() }}</p>
                <p class="mt-1 text-sm text-gray-600 break-all"><a href="{{ $class->join_url }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline">{{ $class->join_url }}</a>@if($class->meeting_code) · {{ $class->meeting_code }}@endif</p>
                @if($class->description)<div class="mt-3 text-sm text-gray-700">{!! \App\Support\RichText::render($class->description) !!}</div>@endif
                <p class="mt-3 text-xs text-gray-500">Scheduled by {{ $class->creator->name ?? 'staff' }}@if($class->reminder_sent_at) · reminder sent @datetime($class->reminder_sent_at)@endif</p>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                @unless($class->hasEnded() || $class->isCancelled())
                    <a href="{{ $class->join_url }}" target="_blank" rel="noopener" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Start / join</a>
                @endunless
                <a href="{{ route('live-classes.calendar', $class) }}" class="{{ $btn }}">Add to calendar</a>
                <a href="{{ route('admin.live-classes.edit', $class) }}" class="{{ $btn }}">Edit</a>
                @unless($class->hasEnded())
                <form method="POST" action="{{ route('admin.live-classes.cancel', $class) }}" onsubmit="return confirm('{{ $class->isCancelled() ? 'Put this class back on and tell students?' : 'Cancel this class and tell students?' }}')">
                    @csrf
                    <button type="submit" class="{{ $btn }}">{{ $class->isCancelled() ? 'Un-cancel' : 'Cancel class' }}</button>
                </form>
                @endunless
                <form method="POST" action="{{ route('admin.live-classes.destroy', $class) }}" onsubmit="return confirm('Delete this class, its attendance and recording?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="px-3 py-2 border border-red-200 bg-white text-red-700 rounded-lg text-sm font-medium hover:bg-red-50">Delete</button>
                </form>
            </div>
        </div>
    </div>

    {{-- Attendance --}}
    <section id="attendance" class="bg-white rounded-lg shadow-sm border border-gray-200 scroll-mt-6">
        <div class="p-6 border-b border-gray-100 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">Attendance</h3>
                <p class="text-sm text-gray-500">Students who click <em>Join</em> in the LMS are marked present automatically (late after {{ \App\Models\LiveClass::LATE_AFTER_MINUTES }} minutes). Change anything below.</p>
            </div>
            <div class="flex flex-wrap gap-2 text-xs">
                <span class="px-2.5 py-1 rounded-full bg-green-100 text-green-800 font-medium">{{ $summary['present'] }} present</span>
                <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-medium">{{ $summary['late'] }} late</span>
                <span class="px-2.5 py-1 rounded-full bg-red-100 text-red-700 font-medium">{{ $summary['absent'] }} absent</span>
                <span class="px-2.5 py-1 rounded-full bg-sky-100 text-sky-800 font-medium">{{ $summary['excused'] }} excused</span>
                <span class="px-2.5 py-1 rounded-full bg-gray-100 text-gray-700 font-medium">{{ $summary['unmarked'] }} not marked</span>
                <span class="px-2.5 py-1 rounded-full bg-primary-50 text-primary-800 font-semibold">{{ $summary['rate'] }}% attended</span>
            </div>
        </div>

        @if($roster->isEmpty())
            <p class="p-8 text-center text-sm text-gray-500">No students are enrolled in this course yet.</p>
        @else
        <form method="POST" action="{{ route('admin.live-classes.attendance.update', $class) }}">
            @csrf @method('PUT')
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <caption class="sr-only">Attendance for {{ $class->title }}</caption>
                    <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                        <tr><th scope="col" class="px-4 py-3 text-left">Student</th><th scope="col" class="px-4 py-3 text-left">Joined</th><th scope="col" class="px-4 py-3 text-left">Status</th><th scope="col" class="px-4 py-3 text-left">Note</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($roster as $row)
                        @php $s = $row['student']; $a = $row['attendance']; @endphp
                        <tr>
                            <td class="px-4 py-3"><p class="font-medium text-gray-900">{{ $s->name }}</p><p class="text-xs text-gray-500">{{ $s->email }}</p></td>
                            <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $a?->joined_at ? \App\Support\Regional::time($a->joined_at) . ($a->join_count > 1 ? ' (' . $a->join_count . '×)' : '') : '—' }}</td>
                            <td class="px-4 py-3">
                                <label for="st_{{ $s->id }}" class="sr-only">Status for {{ $s->name }}</label>
                                <select id="st_{{ $s->id }}" name="status[{{ $s->id }}]" class="min-w-[9.5rem] pl-2 pr-8 py-1.5 border border-gray-300 rounded-lg text-sm {{ LiveClassAttendance::badgeClasses($a?->status) }}">
                                    <option value="">Not marked</option>
                                    @foreach(LiveClassAttendance::STATUSES as $key => $label)<option value="{{ $key }}" @selected($a?->status === $key)>{{ $label }}</option>@endforeach
                                </select>
                            </td>
                            <td class="px-4 py-3 min-w-[12rem]"><label for="nt_{{ $s->id }}" class="sr-only">Note for {{ $s->name }}</label><input id="nt_{{ $s->id }}" type="text" name="note[{{ $s->id }}]" maxlength="255" value="{{ $a?->note }}" placeholder="—" class="{{ $field }}"></td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4 border-t border-gray-100 flex flex-col sm:flex-row gap-2 sm:items-center sm:justify-end">
                <a href="{{ route('admin.live-classes.attendance.export', $class) }}" class="{{ $btn }} text-center">Download CSV</a>
                @if($summary['unmarked'])
                <button type="submit" form="rest-absent" class="{{ $btn }}">Mark {{ $summary['unmarked'] }} not marked as absent</button>
                @endif
                <button type="submit" class="px-5 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Save attendance</button>
            </div>
        </form>
        <form id="rest-absent" method="POST" action="{{ route('admin.live-classes.attendance.absent', $class) }}">@csrf</form>
        @endif
    </section>

    {{-- Recording --}}
    <section id="recording" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6 scroll-mt-6">
        <h3 class="text-lg font-semibold text-gray-900">Recording</h3>
        @if($class->hasRecording())
            <div class="mt-4 space-y-3">
                @if($class->recording_path)
                    <video controls preload="metadata" class="w-full max-h-[420px] rounded-lg bg-black" src="{{ $class->recordingFileUrl() }}"></video>
                @else
                    <p class="text-sm"><a href="{{ $class->recording_url }}" target="_blank" rel="noopener" class="text-primary-700 hover:underline break-all">{{ $class->recording_url }}</a></p>
                @endif
                <div class="flex items-center justify-between gap-3">
                    <p class="text-xs text-gray-500">Added @datetime($class->recording_added_at). Students see it on the class page.</p>
                    <form method="POST" action="{{ route('admin.live-classes.recording.destroy', $class) }}" onsubmit="return confirm('Remove the recording?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-sm font-medium text-red-600 hover:text-red-800">Remove</button>
                    </form>
                </div>
            </div>
        @endif
        <form method="POST" action="{{ route('admin.live-classes.recording.store', $class) }}" enctype="multipart/form-data" class="mt-4 grid md:grid-cols-[1fr_auto_1fr_auto] gap-3 md:items-end">
            @csrf
            <div>
                <label for="recording_file" class="block text-sm font-medium text-gray-700 mb-1">{{ $class->hasRecording() ? 'Replace with a video' : 'Upload the video' }}</label>
                <input id="recording_file" type="file" name="recording_file" accept="video/*,audio/*" class="block w-full text-sm text-gray-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-primary-50 file:text-primary-700 file:font-medium">
                <p class="mt-1 text-xs text-gray-500">MP4, MOV, WebM… up to {{ round(config('lms.uploads.max_kb.video') / 1024) }} MB</p>
            </div>
            <p class="text-sm text-gray-400 md:pb-7 text-center">or</p>
            <div>
                <label for="recording_url" class="block text-sm font-medium text-gray-700 mb-1">Paste a link</label>
                <input id="recording_url" type="url" name="recording_url" maxlength="1000" placeholder="Zoom cloud, Google Drive or YouTube link" class="{{ $field }}">
                <p class="mt-1 text-xs text-gray-500">&nbsp;</p>
            </div>
            <button type="submit" class="px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700 md:mb-6">Save recording</button>
        </form>
    </section>
</div>
@endsection
