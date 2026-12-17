<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Seo\SeoRobots;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Outside production every response carries `X-Robots-Tag: noindex, nofollow`, so a staging copy stays out of search
 * results even for a file that has no <head> (a PDF, the sitemap). The environment alone decides (SeoRobots).
 */
final class AddRobotsHeader
{
    public function __construct(private readonly SeoRobots $robots) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->robots->production()) {
            $response->headers->set('X-Robots-Tag', SeoRobots::NOINDEX_NOFOLLOW);
        }

        return $response;
    }
}
