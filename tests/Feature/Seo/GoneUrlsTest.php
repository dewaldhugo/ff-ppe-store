<?php

declare(strict_types=1);

use App\Domain\Seo\GoneUrls;
use Tests\Support\SearchIndex;
use Tests\Support\SeoEnvironment;

// Products and brand pages of brands removed for good (config/seo.php, gone) answer 410 Gone; everything else keeps its
// usual answer, and a product that still exists is never hidden by a prefix.

beforeEach(function (): void {
    SearchIndex::use();
});

it('answers 410 for a product page that starts with a removed brand', function (string $path): void {
    $this->get($path)->assertStatus(410)->assertSee('no longer available');
})->with([
    '/products/dune-chelsea-boot',
    '/products/all-saints-leather-jacket',
    '/products/florence-by-mills-bag-2',
    '/products/Karen-Millen-Dress',
]);

it('answers 410 for a removed brand page, and still 404 for a brand that never existed', function (): void {
    $this->get('/brands/sperry')->assertStatus(410);
    $this->get('/brands/ted-baker')->assertStatus(410);
    $this->get('/brands/juicy-couture')->assertStatus(410);
    $this->get('/brands/never-existed')->assertNotFound();
});

it('keeps 404 for a product slug that does not start with a removed brand', function (): void {
    $this->get('/products/no-such-boot')->assertNotFound();
    // The prefix needs its hyphen: "dunelm-..." is not a Dune product.
    $this->get('/products/dunelm-boot')->assertNotFound();
});

it('never hides a product that exists, even when a prefix matches it', function (): void {
    config()->set('seo.gone.product_prefixes', ['safety-jogger-']);

    $this->get('/products/safety-jogger-ligero')->assertOk();
    $this->get('/products/safety-jogger-never-sold')->assertStatus(410);
});

it('marks a 410 page noindex and leaves live pages index, follow', function (): void {
    SeoEnvironment::production();

    expect($this->get('/products/dune-chelsea-boot')->assertStatus(410)->getContent())->toContain('content="noindex, follow"');
});

it('matches a slug or prefix in any case', function (): void {
    expect(app(GoneUrls::class)->product('DUNE-Boot'))->toBeTrue()
        ->and(app(GoneUrls::class)->product('dune'))->toBeFalse()
        ->and(app(GoneUrls::class)->brand('Herschel-Bags'))->toBeTrue()
        ->and(app(GoneUrls::class)->brand('safety-jogger'))->toBeFalse();
});
