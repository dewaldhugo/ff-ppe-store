<?php

declare(strict_types=1);

use Tests\Support\SeoEnvironment;

it('serves the production rules, and the sitemap, in production', function (): void {
    SeoEnvironment::production();
    config()->set('app.url', 'https://frontlinesafetygear.com');

    $response = $this->get('/robots.txt')->assertOk();

    expect($response->headers->get('Content-Type'))->toStartWith('text/plain')
        ->and($response->getContent())->toBe(<<<'TXT'
            User-agent: *
            Disallow: /admin
            Disallow: /horizon
            Disallow: /cart
            Disallow: /checkout
            Disallow: /account
            Disallow: /login
            Disallow: /search$
            Disallow: /search?
            Disallow: /compare
            Disallow: /request-a-quote

            Sitemap: https://frontlinesafetygear.com/sitemap.xml

            TXT);
});

it('closes the whole site outside production', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);

    expect($this->get('/robots.txt')->assertOk()->getContent())->toBe("User-agent: *\nDisallow: /\n");
})->with(['testing', 'local', 'staging']);

it('never disallows the products, the listings, ?page= or ?colour= in production', function (): void {
    SeoEnvironment::production();

    $rules = (string) $this->get('/robots.txt')->getContent();

    foreach (['/products', '/shop', '/brands', 'page=', 'colour=', '/about'] as $needle) {
        expect($rules)->not->toContain('Disallow: '.$needle)->and($rules)->not->toContain('Disallow: /*');
    }

    expect($rules)->not->toContain('Disallow: /'."\n");
});

it('has no static robots.txt for the web server to answer with', function (): void {
    expect(file_exists(public_path('robots.txt')))->toBeFalse();
});
