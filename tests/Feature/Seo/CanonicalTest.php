<?php

declare(strict_types=1);

use App\Domain\Seo\CanonicalUrl;
use Tests\Support\SearchIndex;

const CANONICAL_BASE = 'https://frontlinesafetygear.com';

beforeEach(function (): void {
    SearchIndex::use();
    config()->set('app.url', CANONICAL_BASE);
    // The fixture catalogue is too small for a second page of 40: one product a page gives it several.
    config()->set('store.listing_per_page', 1);
});

/** The href of the page's one canonical link, or null when it has none. */
function canonicalOf(string $html): ?string
{
    preg_match_all('#<link rel="canonical" href="([^"]*)">#', $html, $matches);

    expect($matches[1])->toHaveCount(count($matches[1]) > 0 ? 1 : 0);

    return isset($matches[1][0]) ? html_entity_decode($matches[1][0]) : null;
}

it('points a clean product URL at itself', function (): void {
    $html = $this->get('/products/safety-jogger-ligero')->assertOk()->getContent();

    expect(canonicalOf($html))->toBe(CANONICAL_BASE.'/products/safety-jogger-ligero');
});

it('points a colour variant URL at the clean product URL, without the query string', function (): void {
    $html = $this->get('/products/safety-jogger-ligero?colour=black')->assertOk()->getContent();

    expect(canonicalOf($html))->toBe(CANONICAL_BASE.'/products/safety-jogger-ligero');
});

it('gives every paginated listing a self-referencing canonical that keeps the page number', function (string $path): void {
    expect(canonicalOf($this->get($path.'?page=2')->assertOk()->getContent()))->toBe(CANONICAL_BASE.$path.'?page=2')
        // Page 1 is the plain URL: it never points at ?page=1, and page 2 never points at page 1.
        ->and(canonicalOf($this->get($path.'?page=1')->assertOk()->getContent()))->toBe(CANONICAL_BASE.$path)
        ->and(canonicalOf($this->get($path)->assertOk()->getContent()))->toBe(CANONICAL_BASE.$path);
})->with(['/shop/safety-footwear', '/brands/amblers']);

it('points a filtered or sorted listing at the unfiltered listing, keeping the page', function (string $query, string $expected): void {
    $html = $this->get('/shop/safety-footwear'.$query)->assertOk()->getContent();

    expect(canonicalOf($html))->toBe(CANONICAL_BASE.'/shop/safety-footwear'.$expected);
})->with([
    'a filter' => ['?brand[0]=Centek', ''],
    'a sort' => ['?sort=price-asc', ''],
    'a filter and a sort' => ['?brand[0]=Centek&sort=price-desc&in_stock=1', ''],
    'a tracking parameter' => ['?utm_source=x', ''],
    'a tracking parameter on page 3' => ['?utm_source=x&page=3', '?page=3'],
    'a sort on page 2' => ['?sort=price-asc&page=2', '?page=2'],
]);

it('points a brand listing with a filter at the unfiltered brand page', function (): void {
    expect(canonicalOf($this->get('/brands/amblers?sort=price-asc&page=2')->assertOk()->getContent()))
        ->toBe(CANONICAL_BASE.'/brands/amblers?page=2');
});

it('gives a page that is not paginated, such as /shop and /brands, the clean URL whatever its query', function (string $path): void {
    expect(canonicalOf($this->get($path.'?page=3')->assertOk()->getContent()))->toBe(CANONICAL_BASE.$path);
})->with(['/shop', '/brands']);

it('gives the home page and a page that passes no canonical a canonical of its own', function (): void {
    expect(canonicalOf($this->get('/')->assertOk()->getContent()))->toBe(CANONICAL_BASE)
        ->and(canonicalOf($this->get('/careers')->assertOk()->getContent()))->toBe(CANONICAL_BASE.'/careers')
        ->and(canonicalOf($this->get('/careers?utm_source=x')->assertOk()->getContent()))->toBe(CANONICAL_BASE.'/careers');
});

it('builds every canonical from APP_URL, never from the host of the request', function (): void {
    $html = $this->get('https://www.example.test/products/safety-jogger-ligero?colour=black')->assertOk()->getContent();

    expect(canonicalOf($html))->toBe(CANONICAL_BASE.'/products/safety-jogger-ligero');

    expect(canonicalOf($this->get('http://203.0.113.9/shop/safety-footwear?page=2')->assertOk()->getContent()))
        ->toBe(CANONICAL_BASE.'/shop/safety-footwear?page=2');
});

it('makes every canonical absolute, https, on the site address, with no trailing slash', function (string $url): void {
    $canonical = canonicalOf($this->get($url)->assertOk()->getContent());

    expect($canonical)->toStartWith(CANONICAL_BASE)
        ->and($canonical)->not->toEndWith('/')
        ->and($canonical)->not->toContain('#');
})->with(['/', '/about', '/shop', '/shop/safety-footwear', '/brands', '/brands/amblers', '/products/safety-jogger-ligero', '/privacy', '/size-guide']);

it('normalises a URL onto the configured address', function (): void {
    $canonicals = app(CanonicalUrl::class);

    expect($canonicals->normalise('http://localhost/products/x/'))->toBe(CANONICAL_BASE.'/products/x')
        ->and($canonicals->normalise('https://www.other.test/shop?page=2'))->toBe(CANONICAL_BASE.'/shop?page=2')
        ->and($canonicals->normalise('/'))->toBe(CANONICAL_BASE)
        ->and($canonicals->forPath('sitemap.xml'))->toBe(CANONICAL_BASE.'/sitemap.xml');

    config()->set('app.url', 'https://frontlinesafetygear.com/');

    expect($canonicals->forPath('/about'))->toBe(CANONICAL_BASE.'/about');
});
