{{ $announcement->title }}
{{ str_repeat('=', min(60, mb_strlen($announcement->title))) }}

{{ $announcement->body }}

--
{{ $announcement->author->name ?? 'Staff' }}{{ $announcement->course ? ' · ' . $announcement->course->title : '' }}
{{ $announcement->organization->name ?? '' }}

@if($announcement->audience === 'course' && $announcement->course_id)
Open the course: {{ route('student.courses.show', $announcement->course_id) }}
@else
See all announcements: {{ route('announcements.inbox') }}
@endif

You can choose which emails you get here: {{ route('notifications.preferences') }}
