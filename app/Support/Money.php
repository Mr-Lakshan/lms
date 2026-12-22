<?php

namespace App\Support;

/** Currencies the payment gateways accept here (all with 2 decimal places). */
class Money
{
    public const CURRENCIES = [
        'INR' => ['₹', 'Indian Rupee'],
        'USD' => ['$', 'US Dollar'],
        'EUR' => ['€', 'Euro'],
        'GBP' => ['£', 'British Pound'],
        'AED' => ['AED ', 'UAE Dirham'],
        'AUD' => ['A$', 'Australian Dollar'],
        'CAD' => ['C$', 'Canadian Dollar'],
        'SGD' => ['S$', 'Singapore Dollar'],
    ];

    public const DEFAULT = 'INR';

    public static function symbol(?string $currency): string
    {
        return self::CURRENCIES[strtoupper((string) $currency)][0] ?? strtoupper((string) $currency) . ' ';
    }

    public static function format($amount, ?string $currency): string
    {
        $amount = (float) $amount;
        $decimals = fmod($amount, 1.0) == 0.0 ? 0 : 2;

        return self::symbol($currency) . number_format($amount, $decimals);
    }

    /** Smallest unit (paise / cents) for the gateways. */
    public static function minor($amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
