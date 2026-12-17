<?php

declare(strict_types=1);

return [

    /*
    | Route names that must never be indexed (App\Domain\Seo\SeoRobots). Everything else is `index, follow`.
    | Patterns use Str::is wildcards. This list and the non-production rule are the only robots logic in the app.
    */
    'noindex_routes' => [
        'search', 'search.*',
        'quote',
        'compare', 'compare.*',
        'login', 'register', 'logout', 'password.*', 'verification.*',
        'account', 'account.*',
        'cart',
        'checkout', 'checkout.*',
        'favourites', 'favourites.*',
        'unsubscribe',
    ],

    /*
    | The `<lastmod>` of the pages that have no products behind them. A page is only worth a new date when its
    | words change: bump the date here when you edit the page. The defaults are the dates of the last commit that
    | touched each view. Keys are route names. A route in the sitemap with no entry here gets `default_lastmod`.
    */
    'static_pages' => [
        'home' => '2026-12-13',
        'about' => '2026-12-13',
        'contact' => '2026-12-13',
        'wear-trials' => '2026-12-13',
        'size-guide' => '2026-12-13',
        'technical-features' => '2026-12-13',
        'videos' => '2026-12-13',
        'tiger-grip' => '2026-12-13',
        'careers' => '2026-12-13',
        'terms' => '2026-12-11',
        'privacy' => '2026-12-12',
        'cookies' => '2026-12-12',
        'accessibility' => '2026-12-11',
        'delivery' => '2026-12-11',
        'returns' => '2026-12-11',
    ],

    'default_lastmod' => '2026-12-13',

    'sitemap' => [
        // Google allows 50,000 URLs and 50 MB per file. 10,000 leaves a wide margin.
        'urls_per_file' => 10000,

        // Where `seo:sitemaps` writes the files (served by SitemapController). Under storage so a release switch keeps them.
        'directory' => storage_path('app/sitemaps'),
    ],

];
