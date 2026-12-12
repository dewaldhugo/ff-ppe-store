<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Reads the visitor's cookie consent choice, set client-side by the cookie banner
 * (resources/views/components/storefront/cookie-banner.blade.php and resources/js/cookie-consent.js)
 * as a first-party `cookie_consent` cookie holding JSON, e.g. {"analytics":true}. Strictly necessary
 * cookies (session, XSRF-TOKEN, remember me) never need consent and are not covered here.
 */
final class CookieConsent
{
    private const string COOKIE_NAME = 'cookie_consent';

    public static function decided(): bool
    {
        return request()->cookie(self::COOKIE_NAME) !== null;
    }

    public static function analyticsGranted(): bool
    {
        return (self::decode()['analytics'] ?? false) === true;
    }

    /** @return array<string, mixed> */
    private static function decode(): array
    {
        $raw = request()->cookie(self::COOKIE_NAME);

        if (! is_string($raw)) {
            return [];
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
