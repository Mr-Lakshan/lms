<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\Payment;
use App\Payments\GatewayFactory;
use App\Services\PaymentService;
use Illuminate\Http\Request;

/**
 * Webhooks from Razorpay / Stripe: one URL per organization and gateway, so the right
 * secret checks the signature. Confirms payments even if the student closed the browser.
 */
class PaymentWebhookController extends Controller
{
    public function handle(Request $request, string $gateway, Organization $organization, PaymentService $service)
    {
        $driver = GatewayFactory::for($organization, $gateway);
        $event = $driver?->parseWebhook($request);
        if ($event === null) {
            return response()->json(['ok' => false, 'error' => 'invalid signature'], 400);
        }

        if ($event['status'] === 'ignore' || ! $event['order_id']) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        $payment = Payment::where('organization_id', $organization->id)->where('gateway', $gateway)
            ->where('gateway_order_id', $event['order_id'])->first();
        if (! $payment) {
            return response()->json(['ok' => true, 'unknown' => true]);
        }

        $event['status'] === 'paid'
            ? $service->complete($payment, $event['payment_id'])
            : $service->fail($payment, $event['reason']);

        return response()->json(['ok' => true]);
    }
}
