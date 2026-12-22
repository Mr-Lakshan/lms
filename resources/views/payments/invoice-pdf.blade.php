@php
    use App\Support\Money;
    $d = $invoice->data;
    $seller = $d['seller'] ?? [];
    $buyer = $d['buyer'] ?? [];
    $cur = $invoice->currency;
    $refunded = $invoice->payment?->status === 'refunded';
@endphp
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Invoice {{ $invoice->number }}</title>
<style>
    @page { margin: 36px 42px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2937; }
    h1 { font-size: 22px; margin: 0; letter-spacing: 1px; }
    .muted { color: #6b7280; }
    table { width: 100%; border-collapse: collapse; }
    .head td { vertical-align: top; }
    .items { margin-top: 26px; }
    .items th { text-align: left; font-size: 10px; text-transform: uppercase; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 7px 6px; }
    .items td { padding: 9px 6px; border-bottom: 1px solid #f3f4f6; }
    .r { text-align: right; white-space: nowrap; }
    .totals { width: 46%; margin-left: 54%; margin-top: 12px; }
    .totals td { padding: 5px 6px; }
    .grand td { border-top: 2px solid #1f2937; font-size: 13px; font-weight: bold; padding-top: 8px; }
    .stamp { margin-top: 18px; padding: 8px 10px; border: 1px solid #c4b5fd; color: #5b21b6; background: #f5f3ff; }
    .foot { margin-top: 36px; font-size: 10px; color: #6b7280; }
</style>
</head>
<body>
<table class="head">
    <tr>
        <td style="width:55%">
            @if($invoice->organization?->logo)
                @php $logo = \Illuminate\Support\Facades\Storage::disk(config('lms.uploads.disk', 'public'))->path($invoice->organization->logo); @endphp
                @if(is_file($logo))<img src="{{ $logo }}" style="max-height:48px;max-width:180px;margin-bottom:8px"><br>@endif
            @endif
            <strong style="font-size:13px">{{ $seller['name'] ?? '' }}</strong><br>
            @if(! empty($seller['address']))<span class="muted">{!! nl2br(e($seller['address'])) !!}</span><br>@endif
            @if(! empty($seller['tax_id']))<span class="muted">{{ $seller['tax_label'] ?? 'Tax ID' }}: {{ $seller['tax_id'] }}</span><br>@endif
            @if(! empty($seller['email']))<span class="muted">{{ $seller['email'] }}</span>@endif
        </td>
        <td class="r" style="width:45%">
            <h1>{{ ($invoice->tax > 0 && ! empty($seller['tax_id'])) ? 'TAX INVOICE' : 'INVOICE' }}</h1>
            <p style="margin:8px 0 0"><span class="muted">Invoice no.</span> <strong>{{ $invoice->number }}</strong></p>
            <p style="margin:2px 0 0"><span class="muted">Date</span> {{ $invoice->issued_at->format('d M Y') }}</p>
            <p style="margin:2px 0 0"><span class="muted">Status</span> {{ $refunded ? 'Refunded' : 'Paid' }}</p>
        </td>
    </tr>
</table>

<table style="margin-top:24px">
    <tr><td>
        <span class="muted" style="font-size:10px;text-transform:uppercase">Billed to</span><br>
        <strong>{{ $buyer['name'] ?? '' }}</strong><br>
        <span class="muted">{{ $buyer['email'] ?? '' }}</span>
    </td></tr>
</table>

<table class="items">
    <thead><tr><th>Description</th><th class="r">Amount</th></tr></thead>
    <tbody>
        @foreach($d['lines'] ?? [] as $line)
        <tr><td>{{ $line['description'] }}</td><td class="r">{{ Money::format($line['amount'], $cur) }}</td></tr>
        @endforeach
    </tbody>
</table>

<table class="totals">
    <tr><td>Subtotal</td><td class="r">{{ Money::format($invoice->subtotal, $cur) }}</td></tr>
    @if($invoice->tax > 0)
    <tr><td>{{ $seller['tax_label'] ?? 'Tax' }} ({{ rtrim(rtrim(number_format((float) $invoice->tax_rate, 2), '0'), '.') }}%)</td><td class="r">{{ Money::format($invoice->tax, $cur) }}</td></tr>
    @endif
    <tr class="grand"><td>Total</td><td class="r">{{ Money::format($invoice->total, $cur) }} <span style="font-weight:normal;font-size:10px">{{ $cur }}</span></td></tr>
</table>

<p style="margin-top:16px" class="muted">Paid online via {{ $d['gateway'] ?? 'card' }}@if(! empty($d['gateway_payment_id'])) · Payment ID {{ $d['gateway_payment_id'] }}@endif</p>
@if($refunded)
    <div class="stamp">This payment was refunded on {{ $invoice->payment->refunded_at?->format('d M Y') }}.</div>
@endif

<div class="foot">
    @if(! empty($d['footer'])){!! nl2br(e($d['footer'])) !!}<br><br>@endif
    This is a computer-generated invoice.
</div>
</body>
</html>
