<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * The robots directive depends on the environment alone (App\Domain\Seo\SeoRobots), and the test suite runs as `testing`,
 * so a test about what search engines see in production switches the application to it first.
 */
final class SeoEnvironment
{
    public const string INDEX = '<meta name="robots" content="index, follow">';

    public const string NOINDEX_FOLLOW = '<meta name="robots" content="noindex, follow">';

    public const string NOINDEX_NOFOLLOW = '<meta name="robots" content="noindex, nofollow">';

    public static function production(): void
    {
        app()->detectEnvironment(fn (): string => 'production');
    }

    public static function staging(): void
    {
        app()->detectEnvironment(fn (): string => 'staging');
    }
}
