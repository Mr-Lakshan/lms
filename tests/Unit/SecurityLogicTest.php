<?php

namespace Tests\Unit;

use App\Security\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Two-factor codes (RFC 6238) — no framework needed. */
class SecurityLogicTest extends TestCase
{
    public static function rfcVectors(): array
    {
        // RFC 6238 appendix B, SHA-1, last 6 digits
        return [[59, '287082'], [1111111109, '081804'], [1111111111, '050471'], [1234567890, '005924'], [2000000000, '279037'], [20000000000, '353130']];
    }

    #[DataProvider('rfcVectors')]
    public function test_totp_codes_match_the_rfc(int $time, string $code): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame($code, Totp::code($secret, Totp::step($time)));
    }

    public function test_base32_round_trip_and_secret_format(): void
    {
        foreach (['', 'f', 'fo', 'foo', 'foob', 'fooba', 'foobar', random_bytes(20)] as $bytes) {
            $this->assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
        }
        $this->assertSame('MZXW6YTBOI', Totp::base32Encode('foobar'));
        $this->assertSame('foobar', Totp::base32Decode('mzxw 6ytb-oi======'));   // spaces, dashes, padding, lower case
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::generateSecret());
        $this->assertNotSame(Totp::generateSecret(), Totp::generateSecret());
    }

    public function test_verify_window_and_bad_input(): void
    {
        $secret = Totp::generateSecret();
        $t = 1_700_000_000;
        $now = Totp::step($t);
        foreach ([-1, 0, 1] as $drift) {
            $this->assertSame($now + $drift, Totp::verify($secret, Totp::code($secret, $now + $drift), $t));
        }
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $now + 2), $t));
        $this->assertNull(Totp::verify($secret, Totp::code($secret, $now), $t, 0) === null ? null : (Totp::verify($secret, Totp::code($secret, $now - 1), $t, 0)));
        foreach (['', '12345', '1234567', 'abcdef', '12 34 5x'] as $bad) {
            $this->assertNull(Totp::verify($secret, $bad, $t));
        }
        $this->assertSame($now, Totp::verify($secret, implode(' ', str_split(Totp::code($secret, $now), 3)), $t)); // "123 456"
    }

    public function test_otpauth_uri(): void
    {
        $uri = Totp::uri('ABC', 'ravi+test@school.in', 'St. Mary\'s & Co');
        $this->assertStringStartsWith('otpauth://totp/St.%20Mary%27s%20%26%20Co:ravi%2Btest%40school.in?', $uri);
        parse_str(parse_url($uri, PHP_URL_QUERY), $q);
        $this->assertSame(['secret' => 'ABC', 'issuer' => "St. Mary's & Co", 'algorithm' => 'SHA1', 'digits' => '6', 'period' => '30'], $q);
    }
}
