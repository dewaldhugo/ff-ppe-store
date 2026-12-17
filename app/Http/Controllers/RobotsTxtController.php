<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Seo\CanonicalUrl;
use App\Domain\Seo\SeoRobots;
use Illuminate\Http\Response;

/**
 * /robots.txt, by environment. Production keeps crawlers out of the admin, the account and the pages with nothing to
 * index, and points at the sitemap. It never Disallows a product or listing URL, `?page=` or `?colour=`: a crawler must
 * fetch those to read their canonical. Everywhere else the whole site is closed (public/robots.txt must not exist, or the
 * web server would answer for it instead).
 */
final class RobotsTxtController
{
    private const array PRODUCTION_DISALLOW = [
        '/admin',
        '/horizon',
        '/cart',
        '/checkout',
        '/account',
        '/login',
        '/search$',
        '/search?',
        '/compare',
        '/request-a-quote',
    ];

    public function __invoke(SeoRobots $robots, CanonicalUrl $canonicals): Response
    {
        $lines = ['User-agent: *'];

        if ($robots->production()) {
            foreach (self::PRODUCTION_DISALLOW as $path) {
                $lines[] = 'Disallow: '.$path;
            }

            $lines[] = '';
            $lines[] = 'Sitemap: '.$canonicals->forPath('/sitemap.xml');
        } else {
            $lines[] = 'Disallow: /';
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
