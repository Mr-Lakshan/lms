@extends('layouts.student')

@section('title', 'My Progress')

@section('content')
    @include('reports._student-report', ['staffView' => false, 'exportUrl' => route('student.reports.export')])
@endsection

@push('scripts')
    @vite('resources/js/analytics.js')
@endpush
