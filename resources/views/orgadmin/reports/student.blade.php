@extends($panelLayout ?? 'layouts.orgadmin')

@section('title', 'Learning report - ' . $student->name)

@section('content')
    @include('reports._student-report', ['staffView' => true, 'exportUrl' => route('admin.reports.student.export', $student)])
@endsection

@push('scripts')
    @vite('resources/js/analytics.js')
@endpush
