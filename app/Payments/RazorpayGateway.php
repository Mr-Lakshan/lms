<?php

namespace App\Payments;

use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Razorpay (India: UPI, cards, netbanking, wallets).
 * Flow: create an Order → Razorpay Checkout popup on our page → verify the signature it returns.
 * Webhooks (payment.captured / order.paid / payment.failed) confirm payments if the browser never comes back.
 */
class RazorpayGateway implements PaymentGateway
{
    private const API = 'https://api.razorpay.com/v1';

    public function __construct(private string $keyId, private string $keySecret, private ?string $webhookSecret = null)
    {
    }

    public function key(): string { return 'razorpay'; }

    public function name(): string { return 'Razorpay'; }

    public function publicKey(): string { return $this->keyId; }

    public function isTestMode(): bool { return str_starts_with($this->keyId, 'rzp_test_'); }

    private function http(): PendingRequest
    {
        return Http::withBasicAuth($this->keyId, $this->keySecret)->acceptJson()->timeout(20);
    }

    public function createCheckout(Payment $payment, array $urls): array
    {
        $response = $this->http()->post(self::API . '/orders', [
            'amount' => Money::minor($payment->total),
            'currency' => $payment->currency,
            'receipt' => 'lms-' . $payment->id,
            'payment_capture' => 1,
            'notes' => ['lms_payment_id' => (string) $payment->id, 'description' => mb_substr($payment->description, 0, 250)],
        ]);

        if (! $response->successful() || ! $response->json('id')) {
            throw new GatewayException('Razorpay: ' . ($response->json('error.description') ?? 'could not create the order (HTTP ' . $response->status() . ')'));
        }

        return ['order_id' => $response->json('id'), 'redirect_url' => null];
    }

    public function confirmReturn(Payment $payment, Request $request): ?string
    {
        $orderId = (string) $request->input('razorpay_order_id');
        $paymentId = (string) $request->input('razorpay_payment_id');
        $signature = (string) $request->input('razorpay_signature');

        if ($orderId === '' || $paymentId === '' || $orderId !== $payment->gateway_order_id) {
            return null;
        }
        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $this->keySecret);

        return hash_equals($expected, $signature) ? $paymentId : null;
    }

    public function parseWebhook(Request $request): ?array
    {
        if (! $this->webhookSecret) {
            return null;
        }
        $expected = hash_hmac('sha256', $request->getContent(), $this->webhookSecret);
        if (! hash_equals($expected, (string) $request->header('X-Razorpay-Signature'))) {
            return null;
        }

        $event = (string) $request->input('event');
        $p = $request->input('payload.payment.entity', []);
        $orderId = $request->input('payload.order.entity.id') ?? ($p['order_id'] ?? null);

        return match ($event) {
            'payment.captured', 'order.paid' => ['order_id' => $orderId, 'payment_id' => $p['id'] ?? null, 'status' => 'paid', 'reason' => null],
            'payment.failed' => ['order_id' => $orderId, 'payment_id' => $p['id'] ?? null, 'status' => 'failed', 'reason' => $p['error_description'] ?? 'Payment failed'],
            default => ['order_id' => $orderId, 'payment_id' => null, 'status' => 'ignore', 'reason' => null],
        };
    }

    public function refund(Payment $payment): string
    {
        $response = $this->http()->post(self::API . '/payments/' . $payment->gateway_payment_id . '/refund', [
            'amount' => Money::minor($payment->total),
            'notes' => ['lms_payment_id' => (string) $payment->id],
        ]);
        if (! $response->successful() || ! $response->json('id')) {
            throw new GatewayException('Razorpay refund failed: ' . ($response->json('error.description') ?? 'HTTP ' . $response->status()));
        }

        return $response->json('id');
    }

    public function testConnection(): array
    {
        try {
            $response = $this->http()->get(self::API . '/orders', ['count' => 1]);
        } catch (\Throwable $e) {
            return [false, 'Could not reach Razorpay: ' . $e->getMessage()];
        }

        return $response->successful()
            ? [true, 'Connected to Razorpay' . ($this->isTestMode() ? ' (test mode).' : ' (live mode).')]
            : [false, 'Razorpay rejected the keys: ' . ($response->json('error.description') ?? 'HTTP ' . $response->status())];
    }
}
