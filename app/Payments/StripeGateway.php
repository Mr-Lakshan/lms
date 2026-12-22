<?php

namespace App\Payments;

use App\Models\Payment;
use App\Support\Money;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Stripe (cards and local methods, many currencies).
 * Flow: create a Checkout Session → redirect to Stripe's hosted page → on return, read the session.
 * Webhooks (checkout.session.completed / async_payment_succeeded / async_payment_failed / expired) as backup.
 */
class StripeGateway implements PaymentGateway
{
    private const API = 'https://api.stripe.com/v1';

    /** Webhooks older than this are refused (replay protection), as Stripe recommends. */
    private const TOLERANCE_SECONDS = 300;

    public function __construct(private string $secretKey, private ?string $webhookSecret = null, private ?string $publishableKey = null)
    {
    }

    public function key(): string { return 'stripe'; }

    public function name(): string { return 'Stripe'; }

    public function isTestMode(): bool { return str_starts_with($this->secretKey, 'sk_test_') || str_starts_with($this->secretKey, 'rk_test_'); }

    private function http(): PendingRequest
    {
        return Http::withToken($this->secretKey)->asForm()->acceptJson()->timeout(20);
    }

    public function createCheckout(Payment $payment, array $urls): array
    {
        $response = $this->http()->post(self::API . '/checkout/sessions', [
            'mode' => 'payment',
            'success_url' => $urls['success'] . (str_contains($urls['success'], '?') ? '&' : '?') . 'session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $urls['cancel'],
            'client_reference_id' => (string) $payment->id,
            'customer_email' => $payment->user?->email,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => strtolower($payment->currency),
                    'unit_amount' => Money::minor($payment->total),
                    'product_data' => ['name' => mb_substr($payment->description, 0, 250)],
                ],
            ]],
            'metadata' => ['lms_payment_id' => (string) $payment->id],
            'payment_intent_data' => ['metadata' => ['lms_payment_id' => (string) $payment->id]],
        ]);

        if (! $response->successful() || ! $response->json('url')) {
            throw new GatewayException('Stripe: ' . ($response->json('error.message') ?? 'could not start checkout (HTTP ' . $response->status() . ')'));
        }

        return ['order_id' => $response->json('id'), 'redirect_url' => $response->json('url')];
    }

    public function confirmReturn(Payment $payment, Request $request): ?string
    {
        $sessionId = (string) $request->query('session_id');
        if ($sessionId === '' || $sessionId !== $payment->gateway_order_id) {
            return null;
        }

        $response = $this->http()->get(self::API . '/checkout/sessions/' . $sessionId);
        if (! $response->successful()) {
            return null;
        }

        return $response->json('payment_status') === 'paid' ? ($response->json('payment_intent') ?: $sessionId) : null;
    }

    public function parseWebhook(Request $request): ?array
    {
        if (! $this->webhookSecret || ! $this->validSignature($request->getContent(), (string) $request->header('Stripe-Signature'))) {
            return null;
        }

        $type = (string) $request->input('type');
        $session = $request->input('data.object', []);
        $base = ['order_id' => $session['id'] ?? null, 'payment_id' => $session['payment_intent'] ?? null];

        return match ($type) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $base + [
                'status' => ($session['payment_status'] ?? null) === 'paid' ? 'paid' : 'ignore', 'reason' => null,
            ],
            'checkout.session.async_payment_failed' => $base + ['status' => 'failed', 'reason' => 'The payment did not go through.'],
            'checkout.session.expired' => $base + ['status' => 'failed', 'reason' => 'Checkout expired before payment.'],
            default => $base + ['status' => 'ignore', 'reason' => null],
        };
    }

    private function validSignature(string $payload, string $header): bool
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') {
                $timestamp = (int) $v;
            } elseif ($k === 'v1') {
                $signatures[] = $v;
            }
        }
        if (! $timestamp || ! $signatures || abs(time() - $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $this->webhookSecret);
        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }

        return false;
    }

    public function refund(Payment $payment): string
    {
        $response = $this->http()->post(self::API . '/refunds', [
            'payment_intent' => $payment->gateway_payment_id,
            'metadata' => ['lms_payment_id' => (string) $payment->id],
        ]);
        if (! $response->successful() || ! $response->json('id')) {
            throw new GatewayException('Stripe refund failed: ' . ($response->json('error.message') ?? 'HTTP ' . $response->status()));
        }

        return $response->json('id');
    }

    public function testConnection(): array
    {
        try {
            $response = $this->http()->get(self::API . '/balance');
        } catch (\Throwable $e) {
            return [false, 'Could not reach Stripe: ' . $e->getMessage()];
        }

        return $response->successful()
            ? [true, 'Connected to Stripe' . ($this->isTestMode() ? ' (test mode).' : ' (live mode).')]
            : [false, 'Stripe rejected the key: ' . ($response->json('error.message') ?? 'HTTP ' . $response->status())];
    }
}
