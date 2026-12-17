<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Certificate verification</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if($certificate)
        @include('partials.brand-styles', ['organization' => $certificate->organization])
    @endif
</head>
<body class="font-sans antialiased bg-cream-100 min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-xl">
        <h1 class="text-center text-2xl font-bold text-gray-900 mb-6">Certificate verification</h1>

        @if($certificate)
            <div class="bg-white rounded-xl shadow-sm overflow-hidden">
                @if($certificate->isValid())
                <div class="px-6 py-4 bg-green-50 border-b border-green-100 flex items-center gap-3">
                    <svg class="w-7 h-7 text-green-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                    <p class="font-semibold text-green-800">This certificate is valid.</p>
                </div>
                @else
                <div class="px-6 py-4 bg-red-50 border-b border-red-100">
                    <p class="font-semibold text-red-800">This certificate was revoked on {{ \App\Support\Regional::format($certificate->revoked_at, 'F j, Y') }}.</p>
                </div>
                @endif
                <dl class="p-6 space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Awarded to</dt><dd class="font-semibold text-gray-900 text-right">{{ $certificate->student_name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Course</dt><dd class="font-semibold text-gray-900 text-right">{{ $certificate->course_title }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Issued by</dt><dd class="text-gray-900 text-right">{{ $certificate->organization_name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Date</dt><dd class="text-gray-900 text-right">{{ \App\Support\Regional::format($certificate->issued_at, 'F j, Y') }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-gray-500">Certificate no.</dt><dd class="font-mono text-gray-900 text-right">{{ $certificate->certificate_number }}</dd></div>
                </dl>
            </div>
        @elseif($code)
            <div class="bg-white rounded-xl shadow-sm p-6 text-center">
                <p class="font-semibold text-red-700">No certificate found for "{{ $code }}".</p>
                <p class="mt-1 text-sm text-gray-500">Check the code or certificate number and try again.</p>
            </div>
        @endif

        <form method="GET" action="{{ route('certificates.verify.form') }}" class="mt-6 bg-white rounded-xl shadow-sm p-6">
            <label for="code" class="block text-sm font-medium text-gray-700 mb-2">Verification code or certificate number</label>
            <div class="flex gap-2">
                <input id="code" name="code" type="text" required value="{{ $certificate ? '' : $code }}" placeholder="e.g. CERT-2026-AB12CD34"
                    class="flex-1 px-4 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500">
                <button type="submit" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg text-sm font-semibold hover:bg-primary-700">Verify</button>
            </div>
        </form>
    </div>
</body>
</html>
