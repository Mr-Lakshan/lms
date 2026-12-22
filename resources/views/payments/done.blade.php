@extends('layouts.student')

@section('title', 'Payment')

@section('content')
<div class="max-w-lg mx-auto">
    <div class="bg-white rounded-xl shadow-sm p-8 text-center"
         @if($payment->status === 'pending') x-data="{ tries: 0 }" x-init="let t = setInterval(async () => { tries++; const r = await fetch('{{ route('payments.status', $payment) }}', { headers: { Accept: 'application/json' } }); const d = await r.json(); if (d.status !== 'pending' || tries > 20) { clearInterval(t); location.reload(); } }, 3000)" @endif>
        @if($payment->status === 'paid')
            <div class="mx-auto w-14 h-14 rounded-full bg-green-100 text-green-700 flex items-center justify-center text-2xl" aria-hidden="true">✓</div>
            <h2 class="mt-4 text-2xl font-bold text-gray-900">Payment successful</h2>
            <p class="mt-2 text-gray-600">{{ $payment->description }} · {{ $payment->formattedTotal() }}</p>
            @if($payment->purpose === 'plan' && $payment->subscription)
                <p class="mt-1 text-sm text-gray-600">Your plan is active until <strong>@date($payment->subscription->ends_at)</strong>.</p>
            @endif
            <div class="mt-6 flex flex-col sm:flex-row gap-2 justify-center">
                @if($payment->purpose === 'course' && $payment->course)
                    <a href="{{ route('student.courses.resume', $payment->course) }}" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Start learning</a>
                @else
                    <a href="{{ route('student.courses.index') }}" class="px-5 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Browse courses</a>
                @endif
                @if($payment->invoice)
                    <a href="{{ route('student.invoices.download', $payment->invoice) }}" class="px-5 py-2.5 border border-gray-300 bg-white text-gray-700 rounded-lg font-semibold hover:bg-gray-50">Download invoice</a>
                @endif
            </div>
        @elseif($payment->status === 'pending')
            <div class="mx-auto w-14 h-14 rounded-full bg-amber-100 flex items-center justify-center" aria-hidden="true"><span class="w-6 h-6 border-2 border-amber-600 border-t-transparent rounded-full animate-spin"></span></div>
            <h2 class="mt-4 text-2xl font-bold text-gray-900">Confirming your payment…</h2>
            <p class="mt-2 text-gray-600">This usually takes a few seconds. You can leave this page: we'll notify you when it's confirmed.</p>
        @else
            <div class="mx-auto w-14 h-14 rounded-full bg-red-100 text-red-700 flex items-center justify-center text-2xl" aria-hidden="true">!</div>
            <h2 class="mt-4 text-2xl font-bold text-gray-900">{{ $payment->status === 'refunded' ? 'Payment refunded' : 'Payment not completed' }}</h2>
            @if($payment->failure_reason && $payment->status === 'failed')<p class="mt-2 text-gray-600">{{ $payment->failure_reason }}</p>@endif
            <p class="mt-2 text-sm text-gray-500">If money was taken from your account, it is confirmed or returned automatically. Contact your school if you have questions.</p>
            <a href="{{ $payment->purpose === 'course' && $payment->course_id ? route('student.courses.show', $payment->course_id) : route('student.plans') }}" class="mt-6 inline-block px-5 py-2.5 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Try again</a>
        @endif
    </div>
</div>
@endsection
