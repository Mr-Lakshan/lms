{{ $announcement->title }}
{{ str_repeat('=', min(60, mb_strlen($announcement->title))) }}

{{ $announcement->body }}

--
{{ $announcement->author->name ?? 'Your teacher' }}{{ $announcement->course ? ' · ' . $announcement->course->title : '' }}
{{ $announcement->organization->name ?? '' }}

@if($announcement->course_id)
Open the course: {{ route('student.courses.show', $announcement->course_id) }}
@else
Your dashboard: {{ route('student.dashboard') }}
@endif
