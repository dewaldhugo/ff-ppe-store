<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use Illuminate\Http\Request;

/**
 * Canonical URLs: absolute, on `config('app.url')` (never the host the request came in on), with no trailing slash.
 *
 * Which query a page keeps is the page's own decision (a product keeps none, a listing keeps `page`); this only puts the
 * result on the right host and tidies the shape, so a request on `www.` or an IP address never leaks into a canonical.
 */
final class CanonicalUrl
{
    public function base(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /**
     * Rebuilds a URL (or a path) on the site's own address.
     */
    public function normalise(string $url): string
    {
        $parts = parse_url($url);
        $path = rtrim((string) ($parts['path'] ?? ''), '/');
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

        return $this->base().$path.$query;
    }

    /**
     * The address of the page being served, without its query string: the canonical of a page that did not pass one.
     */
    public function forRequest(Request $request): string
    {
        return $this->normalise($request->url());
    }

    /**
     * @param  array<string, scalar>  $query
     */
    public function forPath(string $path, array $query = []): string
    {
        return $this->normalise('/'.ltrim($path, '/').($query === [] ? '' : '?'.http_build_query($query)));
    }
}
