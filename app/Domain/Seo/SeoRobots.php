<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The one place that decides what search engines may do with a page.
 *
 *  - Outside production: `noindex, nofollow` everywhere (and the X-Robots-Tag header, AddRobotsHeader). It looks only at
 *    the environment, never at a setting that could be left on in production.
 *  - In production: a route in `config('seo.noindex_routes')` is `noindex, follow`; every other route is `index, follow`.
 *  - An error page (a 404 renders the storefront layout on a real route) is `noindex, follow` whatever the route says.
 *
 * Nothing else in the app sets a robots directive: views and components say nothing about it.
 */
final class SeoRobots
{
    public const string INDEX = 'index, follow';

    public const string NOINDEX_FOLLOW = 'noindex, follow';

    public const string NOINDEX_NOFOLLOW = 'noindex, nofollow';

    public function production(): bool
    {
        return app()->environment('production');
    }

    public function directive(?string $routeName, bool $error = false): string
    {
        if (! $this->production()) {
            return self::NOINDEX_NOFOLLOW;
        }

        return $error || ! $this->routeIsIndexable($routeName) ? self::NOINDEX_FOLLOW : self::INDEX;
    }

    public function directiveFor(Request $request, bool $error = false): string
    {
        return $this->directive($request->route()?->getName(), $error);
    }

    /**
     * Whether the route is one that belongs in search results, in production. It does not look at the environment, so the
     * sitemap (which is built wherever the command runs) uses it too. A URL with no route name is not indexable.
     */
    public function routeIsIndexable(?string $routeName): bool
    {
        if ($routeName === null || $routeName === '') {
            return false;
        }

        return ! Str::is(config('seo.noindex_routes'), $routeName);
    }
}
