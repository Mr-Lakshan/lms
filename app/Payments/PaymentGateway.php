<?php

namespace App\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/** What the LMS needs from a payment provider. Implemented with plain HTTPS calls (no SDK). */
interface PaymentGateway
{
    public function key(): string;

    public function name(): string;

    /** Create the order/session at the provider. Returns ['order_id' => ..., 'redirect_url' => ?string]. */
    public function createCheckout(Payment $payment, array $urls): array;

    /** Check the browser's return/callback. Returns the provider's payment id when it is paid, else null. */
    public function confirmReturn(Payment $payment, Request $request): ?string;

    /**
     * Check and read a webhook. Returns null if the signature is wrong, else
     * ['order_id' => ..., 'payment_id' => ?string, 'status' => 'paid'|'failed'|'ignore', 'reason' => ?string].
     */
    public function parseWebhook(Request $request): ?array;

    /** Full refund. Returns the provider's refund id. */
    public function refund(Payment $payment): string;

    /** Quick credentials check. Returns [ok, message]. */
    public function testConnection(): array;

    /** Keys start with rzp_test_ / sk_test_. */
    public function isTestMode(): bool;
}
