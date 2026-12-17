<?php

declare(strict_types=1);

namespace App\Domain\Seo\Sitemap;

use App\Domain\Seo\CanonicalUrl;
use App\Domain\Seo\SeoRobots;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Keeps a URL that must not be in search results out of the sitemap, whatever built the list. A URL is admitted only when
 *
 *  - it is on the site's own address (`config('app.url')`), with no query string, fragment or trailing slash, and in lower case
 *    (the form every storefront route redirects to, so it is its own canonical);
 *  - it matches a real, named route, and that route is `index, follow` under SeoRobots (so no search, account, cart, checkout...).
 *
 * The route is found by matching the URL against the router, not by trusting the code that made the URL. A URL that matches
 * no route would be a 404, so it is refused too.
 */
final class SitemapGuard
{
    public function __construct(
        private readonly SeoRobots $robots,
        private readonly CanonicalUrl $canonicals,
        private readonly Router $router,
    ) {}

    /**
     * Why the URL may not be listed, or null when it may.
     */
    public function violation(string $url): ?string
    {
        $base = $this->canonicals->base();
        $parts = parse_url($url);

        if ($parts === false || ($url !== $base && ! str_starts_with($url, $base.'/'))) {
            return 'not on the site address';
        }

        if (isset($parts['query']) || isset($parts['fragment'])) {
            return 'has a query string or fragment';
        }

        $path = (string) ($parts['path'] ?? '');

        if (str_ends_with($path, '/')) {
            return 'has a trailing slash';
        }

        if (rawurldecode($path) !== mb_strtolower(rawurldecode($path))) {
            return 'is not lower case, so it redirects to another URL';
        }

        if ($this->canonicals->normalise($url) !== $url) {
            return 'is not its own canonical';
        }

        try {
            $route = $this->router->getRoutes()->match(Request::create($url));
        } catch (HttpException) {
            return 'matches no route';
        }

        if (! $this->robots->routeIsIndexable($route->getName())) {
            return 'is not indexable (route '.($route->getName() ?? 'without a name').')';
        }

        return null;
    }

    public function admits(string $url): bool
    {
        return $this->violation($url) === null;
    }
}
