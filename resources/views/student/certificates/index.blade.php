@extends('layouts.student')

@section('title', 'Certificates')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-gray-900">My Certificates</h2>
        <p class="mt-2 text-sm text-gray-600">Certificates are issued automatically when you complete a course.</p>
    </div>

    @if($certificates->isEmpty())
        <div class="bg-white rounded-lg shadow-sm p-12 text-center">
            <p class="text-gray-600">No certificates yet.</p>
            <a href="{{ route('student.courses.mine') }}" class="mt-4 inline-flex px-5 py-2.5 bg-primary-600 text-white rounded-lg font-medium hover:bg-primary-700">Continue learning</a>
        </div>
    @else
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($certificates as $certificate)
        <div class="bg-white rounded-lg shadow-sm overflow-hidden flex flex-col">
            <div class="p-6 bg-gradient-to-br from-amber-50 to-white border-b border-amber-100">
                <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Certificate of Completion</p>
                <p class="mt-2 text-lg font-bold text-gray-900">{{ $certificate->course_title }}</p>
                <p class="mt-1 text-xs text-gray-500">Issued {{ \App\Support\Regional::format($certificate->issued_at, 'F j, Y') }}</p>
            </div>
            <div class="p-5 flex-1 flex flex-col">
                <p class="text-xs text-gray-500">No. {{ $certificate->certificate_number }}</p>
                @if($certificate->score !== null)<p class="text-xs text-gray-500 mt-1">Quiz score {{ rtrim(rtrim(number_format((float) $certificate->score, 1), '0'), '.') }}%</p>@endif
                <div class="mt-auto pt-4 flex gap-2">
                    <a href="{{ route('student.certificates.download', $certificate) }}" class="flex-1 text-center px-4 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Download PDF</a>
                    <a href="{{ route('student.certificates.show', $certificate) }}" class="flex-1 text-center px-4 py-2 bg-white border border-gray-300 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Share</a>
                </div>
            </div>
        </div>
        @endforeach
    </div>
    @endif
</div>
@endsection
