@extends('layouts.student')

@section('title', 'Payment')

@section('content')
<div class="max-w-lg mx-auto">
    <div class="bg-white rounded-xl shadow-sm p-8 text-center">
        <p class="text-sm text-gray-500">{{ $payment->organization->name }}</p>
        <h2 class="mt-1 text-xl font-bold text-gray-900">{{ $payment->description }}</h2>
        <dl class="mt-6 text-sm divide-y divide-gray-100 text-left">
            @if((float) $payment->tax > 0)
            <div class="flex justify-between py-2"><dt class="text-gray-600">Price</dt><dd class="text-gray-900">{{ \App\Support\Money::format($payment->amount, $payment->currency) }}</dd></div>
            <div class="flex justify-between py-2"><dt class="text-gray-600">{{ $payment->organization->paymentConfig()['tax_label'] ?? 'Tax' }}</dt><dd class="text-gray-900">{{ \App\Support\Money::format($payment->tax, $payment->currency) }}</dd></div>
            @endif
            <div class="flex justify-between py-2 text-base"><dt class="font-semibold text-gray-900">Total</dt><dd class="font-bold text-gray-900">{{ $payment->formattedTotal() }}</dd></div>
        </dl>

        <button id="pay-button" type="button" class="mt-6 w-full px-5 py-3 bg-primary-600 text-white rounded-lg font-semibold hover:bg-primary-700">Pay {{ $payment->formattedTotal() }}</button>
        <p class="mt-3 text-xs text-gray-500">Secure payment by Razorpay: UPI, cards, netbanking and wallets.</p>
        <p id="pay-error" class="mt-3 text-sm text-red-600 hidden" role="alert"></p>
        <a href="{{ route('payments.cancel', $payment) }}" class="mt-4 inline-block text-sm text-gray-500 hover:text-gray-700 underline">Cancel</a>
    </div>
</div>

<form id="rzp-form" method="POST" action="{{ route('payments.razorpay', $payment) }}" class="hidden">
    @csrf
    <input type="hidden" name="razorpay_payment_id">
    <input type="hidden" name="razorpay_order_id">
    <input type="hidden" name="razorpay_signature">
</form>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(function () {
    var form = document.getElementById('rzp-form');
    var error = document.getElementById('pay-error');
    var options = {
        key: @json($keyId),
        order_id: @json($payment->gateway_order_id),
        amount: @json(\App\Support\Money::minor($payment->total)),
        currency: @json($payment->currency),
        name: @json($payment->organization->name),
        description: @json($payment->description),
        prefill: { name: @json($payment->user->name), email: @json($payment->user->email) },
        theme: { color: getComputedStyle(document.documentElement).getPropertyValue('--brand-primary').trim() || '#7a4a2e' },
        handler: function (r) {
            form.razorpay_payment_id.value = r.razorpay_payment_id;
            form.razorpay_order_id.value = r.razorpay_order_id;
            form.razorpay_signature.value = r.razorpay_signature;
            form.submit();
        },
        modal: { ondismiss: function () { error.textContent = 'Payment window closed. You have not been charged; click Pay to try again.'; error.classList.remove('hidden'); } }
    };
    function open() {
        if (typeof Razorpay === 'undefined') {
            error.textContent = 'The payment window could not load. Check your internet connection and try again.';
            error.classList.remove('hidden');
            return;
        }
        var rzp = new Razorpay(options);
        rzp.on('payment.failed', function (r) {
            error.textContent = (r.error && r.error.description) || 'The payment failed. Please try again.';
            error.classList.remove('hidden');
        });
        rzp.open();
    }
    document.getElementById('pay-button').addEventListener('click', open);
    window.addEventListener('load', open);
})();
</script>
@endsection
