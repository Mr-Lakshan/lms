@extends('layouts.student')

@section('title', 'Certificate - ' . $certificate->course_title)

@section('content')
<div class="max-w-3xl mx-auto space-y-6" x-data="{ copied: false }">
    <nav class="text-sm text-gray-500">
        <a href="{{ route('student.certificates.index') }}" class="hover:text-primary-600">Certificates</a>
        <span class="mx-2">/</span>
        <span class="text-gray-700 font-medium">{{ $certificate->course_title }}</span>
    </nav>

    <!-- On-screen certificate -->
    <div class="bg-white rounded-xl shadow-sm p-2">
        <div class="border-4 border-double border-primary-600 rounded-lg px-6 py-10 sm:px-12 text-center">
            <p class="text-xs font-semibold uppercase tracking-[0.3em] text-primary-600">Certificate of Completion</p>
            <p class="mt-6 text-sm text-gray-500">This certifies that</p>
            <p class="mt-2 text-3xl font-bold text-gray-900">{{ $certificate->student_name }}</p>
            <p class="mt-4 text-sm text-gray-500">has successfully completed the course</p>
            <p class="mt-2 text-2xl font-semibold text-gray-900">{{ $certificate->course_title }}</p>
            <p class="mt-6 text-sm text-gray-600">{{ $certificate->organization_name }} · {{ \App\Support\Regional::format($certificate->issued_at, 'F j, Y') }}</p>
            <p class="mt-4 text-xs text-gray-400">Certificate no. {{ $certificate->certificate_number }}</p>
        </div>
    </div>

    <div class="bg-white rounded-xl shadow-sm p-6 space-y-5">
        <div class="flex flex-col sm:flex-row gap-3">
            <a href="{{ route('student.certificates.download', $certificate) }}" class="flex-1 text-center px-5 py-3 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Download PDF</a>
            <a href="{{ $certificate->linkedin_url }}" target="_blank" rel="noopener" class="flex-1 text-center px-5 py-3 bg-[#0A66C2] text-white rounded-lg font-semibold hover:opacity-90">Add to LinkedIn</a>
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Verification link</label>
            <div class="flex gap-2">
                <input type="text" readonly value="{{ $certificate->verify_url }}" class="flex-1 px-3 py-2 border border-gray-300 rounded-lg text-sm bg-gray-50" onclick="this.select()">
                <button type="button" class="px-4 py-2 bg-gray-800 text-white rounded-lg text-sm font-medium"
                    @click="navigator.clipboard.writeText(@js($certificate->verify_url)); copied = true; setTimeout(() => copied = false, 2000)"
                    x-text="copied ? 'Copied!' : 'Copy'">Copy</button>
            </div>
            <p class="mt-1 text-xs text-gray-500">Anyone with this link can check that your certificate is genuine. Verification code: <span class="font-mono">{{ $certificate->verification_code }}</span></p>
        </div>
    </div>
</div>
@endsection
