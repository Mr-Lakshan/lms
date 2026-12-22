<?php

namespace App\Payments;

use App\Models\Organization;

/** Builds the organization's chosen gateway from its saved keys (null = payments not set up). */
class GatewayFactory
{
    public static function for(Organization $organization, ?string $gateway = null): ?PaymentGateway
    {
        $gateway ??= $organization->payment_gateway;
        $c = $organization->paymentConfig();

        return match ($gateway) {
            'razorpay' => ! empty($c['razorpay_key_id']) && ! empty($c['razorpay_key_secret'])
                ? new RazorpayGateway($c['razorpay_key_id'], $c['razorpay_key_secret'], $c['razorpay_webhook_secret'] ?? null)
                : null,
            'stripe' => ! empty($c['stripe_secret_key'])
                ? new StripeGateway($c['stripe_secret_key'], $c['stripe_webhook_secret'] ?? null, $c['stripe_publishable_key'] ?? null)
                : null,
            default => null,
        };
    }
}
