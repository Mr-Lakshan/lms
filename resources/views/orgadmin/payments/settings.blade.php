@extends('layouts.orgadmin')

@section('title', 'Payment settings')

@section('content')
@php
    use App\Support\Money;
    $field = 'block w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-primary-500 focus:border-primary-500';
    $label = 'block text-sm font-medium text-gray-700 mb-1';
    $help = 'mt-1 text-xs text-gray-500';
    $saved = fn ($k) => ! empty($c[$k]);
    $secretInput = function ($name, $title, $placeholder = '') use ($field, $label, $help, $saved) {
        $has = $saved($name);
        return '<div><label for="' . $name . '" class="' . $label . '">' . e($title) . '</label>'
            . '<input id="' . $name . '" name="' . $name . '" type="password" autocomplete="new-password" class="' . $field . ' font-mono" placeholder="' . e($has ? '•••••••• (saved, leave empty to keep)' : $placeholder) . '">'
            . ($has ? '<label class="mt-1 flex items-center gap-1.5 text-xs text-gray-600"><input type="checkbox" name="clear_' . $name . '" value="1" class="rounded border-gray-300"> Remove saved value</label>' : '<p class="' . $help . '">Stored encrypted.</p>')
            . '</div>';
    };
    $gw = old('payment_gateway', $org->payment_gateway);
@endphp
<div class="max-w-4xl mx-auto">
    @include('orgadmin.payments._tabs')

    <div class="mb-6 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900">Payment settings</h2>
            <p class="mt-1 text-sm text-gray-600">Payments go straight to your own Razorpay or Stripe account.</p>
        </div>
        @if(\App\Payments\GatewayFactory::for($org))
        <form method="POST" action="{{ route('admin.payments.settings.test') }}">
            @csrf
            <button type="submit" class="px-4 py-2 border border-gray-300 bg-white text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-50">Test connection</button>
        </form>
        @endif
    </div>

    <form method="POST" action="{{ route('admin.payments.settings.update') }}" class="bg-white rounded-lg shadow-sm border border-gray-200 divide-y divide-gray-100" x-data="{ gw: @js($gw ?? '') }">
        @csrf @method('PUT')

        <div class="p-6 grid sm:grid-cols-2 gap-5">
            <div>
                <label for="currency" class="{{ $label }}">Currency</label>
                <select id="currency" name="currency" class="{{ $field }}">
                    @foreach(Money::CURRENCIES as $code => [$symbol, $name])<option value="{{ $code }}" @selected(old('currency', $org->currencyCode()) === $code)>{{ $code }} · {{ $name }} ({{ trim($symbol) }})</option>@endforeach
                </select>
                <p class="{{ $help }}">Used for course prices, plans and invoices. Razorpay mainly accepts INR.</p>
            </div>
            <div>
                <label for="payment_gateway" class="{{ $label }}">Online payments</label>
                <select id="payment_gateway" name="payment_gateway" x-model="gw" class="{{ $field }}">
                    <option value="">Off: no online payments</option>
                    <option value="razorpay">Razorpay (UPI, cards, netbanking, wallets)</option>
                    <option value="stripe">Stripe (cards, international)</option>
                </select>
            </div>
        </div>

        {{-- Razorpay --}}
        <div class="p-6 space-y-4" x-show="gw === 'razorpay'" x-cloak>
            <div>
                <h3 class="text-lg font-semibold text-gray-900">Razorpay keys</h3>
                <p class="text-sm text-gray-500">Razorpay Dashboard → Account &amp; Settings → API Keys. Use <code>rzp_test_</code> keys to try it out first.</p>
            </div>
            <div class="grid sm:grid-cols-2 gap-5">
                <div>
                    <label for="razorpay_key_id" class="{{ $label }}">Key ID</label>
                    <input id="razorpay_key_id" name="razorpay_key_id" type="text" value="{{ old('razorpay_key_id', $c['razorpay_key_id'] ?? '') }}" placeholder="rzp_live_…" class="{{ $field }} font-mono">
                </div>
                {!! $secretInput('razorpay_key_secret', 'Key Secret') !!}
            </div>
            <div class="p-4 rounded-lg bg-gray-50 border border-gray-200 text-sm text-gray-700 space-y-2">
                <p class="font-medium text-gray-900">Webhook (recommended)</p>
                <p>Razorpay Dashboard → Webhooks → Add: URL below, events <code>payment.captured</code>, <code>order.paid</code>, <code>payment.failed</code>, and a secret of your choice. It confirms payments even if a student closes the browser.</p>
                <p class="font-mono text-xs break-all bg-white border border-gray-200 rounded px-2 py-1.5 select-all">{{ $webhooks['razorpay'] }}</p>
                {!! $secretInput('razorpay_webhook_secret', 'Webhook secret') !!}
            </div>
        </div>

        {{-- Stripe --}}
        <div class="p-6 space-y-4" x-show="gw === 'stripe'" x-cloak>
            <div>
                <h3 class="text-lg font-semibold text-gray-900">Stripe keys</h3>
                <p class="text-sm text-gray-500">Stripe Dashboard → Developers → API keys. Use test keys (<code>sk_test_</code>) to try it out first.</p>
            </div>
            <div class="grid sm:grid-cols-2 gap-5">
                <div>
                    <label for="stripe_publishable_key" class="{{ $label }}">Publishable key</label>
                    <input id="stripe_publishable_key" name="stripe_publishable_key" type="text" value="{{ old('stripe_publishable_key', $c['stripe_publishable_key'] ?? '') }}" placeholder="pk_live_…" class="{{ $field }} font-mono">
                </div>
                {!! $secretInput('stripe_secret_key', 'Secret key', 'sk_live_…') !!}
            </div>
            <div class="p-4 rounded-lg bg-gray-50 border border-gray-200 text-sm text-gray-700 space-y-2">
                <p class="font-medium text-gray-900">Webhook (recommended)</p>
                <p>Stripe Dashboard → Developers → Webhooks → Add endpoint: URL below, events <code>checkout.session.completed</code>, <code>checkout.session.async_payment_succeeded</code>, <code>checkout.session.async_payment_failed</code>, <code>checkout.session.expired</code>. Paste its signing secret here.</p>
                <p class="font-mono text-xs break-all bg-white border border-gray-200 rounded px-2 py-1.5 select-all">{{ $webhooks['stripe'] }}</p>
                {!! $secretInput('stripe_webhook_secret', 'Webhook signing secret', 'whsec_…') !!}
            </div>
        </div>

        {{-- Tax & invoices --}}
        <div class="p-6 space-y-5">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">Tax &amp; invoices</h3>
                <p class="text-sm text-gray-500">Every payment gets a numbered invoice the student can download. These details print on it.</p>
            </div>
            <div class="grid sm:grid-cols-3 gap-5">
                <div>
                    <label for="tax_label" class="{{ $label }}">Tax name</label>
                    <input id="tax_label" name="tax_label" type="text" maxlength="20" value="{{ old('tax_label', $c['tax_label'] ?? 'GST') }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="tax_rate" class="{{ $label }}">Tax rate (%)</label>
                    <input id="tax_rate" name="tax_rate" type="number" step="0.01" min="0" max="100" value="{{ old('tax_rate', $c['tax_rate'] ?? 0) }}" class="{{ $field }}">
                    <p class="{{ $help }}">0 = no tax line.</p>
                </div>
                <div>
                    <label for="tax_id" class="{{ $label }}">Your tax number (GSTIN / VAT)</label>
                    <input id="tax_id" name="tax_id" type="text" maxlength="50" value="{{ old('tax_id', $c['tax_id'] ?? '') }}" class="{{ $field }}">
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <input type="hidden" name="prices_include_tax" value="0">
                <input type="checkbox" name="prices_include_tax" value="1" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" @checked(old('prices_include_tax', $c['prices_include_tax'] ?? true))>
                Prices already include tax (students pay the price shown; otherwise tax is added at checkout)
            </label>
            <div class="grid sm:grid-cols-2 gap-5">
                <div>
                    <label for="business_name" class="{{ $label }}">Business name on invoices</label>
                    <input id="business_name" name="business_name" type="text" maxlength="150" value="{{ old('business_name', $c['business_name'] ?? '') }}" placeholder="{{ $org->name }}" class="{{ $field }}">
                </div>
                <div>
                    <label for="invoice_prefix" class="{{ $label }}">Invoice number prefix</label>
                    <input id="invoice_prefix" name="invoice_prefix" type="text" maxlength="15" value="{{ old('invoice_prefix', $c['invoice_prefix'] ?? 'INV-') }}" class="{{ $field }} font-mono">
                    <p class="{{ $help }}">Numbers look like {{ ($c['invoice_prefix'] ?? 'INV-') . now()->format('Y') }}-00001.</p>
                </div>
                <div>
                    <label for="business_address" class="{{ $label }}">Address</label>
                    <textarea id="business_address" name="business_address" rows="3" maxlength="500" class="{{ $field }}">{{ old('business_address', $c['business_address'] ?? '') }}</textarea>
                </div>
                <div>
                    <label for="invoice_footer" class="{{ $label }}">Note at the bottom of invoices</label>
                    <textarea id="invoice_footer" name="invoice_footer" rows="3" maxlength="500" placeholder="Thank you for learning with us!" class="{{ $field }}">{{ old('invoice_footer', $c['invoice_footer'] ?? '') }}</textarea>
                </div>
            </div>
        </div>

        <div class="p-6 flex justify-end">
            <button type="submit" class="px-5 py-2 bg-primary-600 text-white rounded-lg text-sm font-medium hover:bg-primary-700">Save payment settings</button>
        </div>
    </form>
</div>
@endsection
