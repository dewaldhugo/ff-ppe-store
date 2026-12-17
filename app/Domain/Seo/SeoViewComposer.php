<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Gives the page layouts what they print in the head: the robots directive, the canonical link and whether the
 * page is one that is shared (Open Graph tags). Views never decide any of it. A page only passes the canonical it
 * wants (`canonical`) and, for an error page, `error`.
 */
final class SeoViewComposer
{
    public function __construct(
        private readonly SeoRobots $robots,
        private readonly CanonicalUrl $canonicals,
        private readonly Request $request,
    ) {}

    public function compose(View $view): void
    {
        $data = $view->getData();
        $error = (bool) ($data['error'] ?? false);
        $route = $this->request->route()?->getName();
        $indexableRoute = ! $error && $this->robots->routeIsIndexable($route);

        $given = $data['canonical'] ?? null;
        $canonical = match (true) {
            $error => null,
            is_string($given) && $given !== '' => $this->canonicals->normalise($given),
            $indexableRoute => $this->canonicals->forRequest($this->request),
            default => null,
        };

        $view->with([
            'seoRobots' => $this->robots->directive($route, $error),
            'seoCanonical' => $canonical,
            'seoShareable' => $indexableRoute,
        ]);
    }
}
