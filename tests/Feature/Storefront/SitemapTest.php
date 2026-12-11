<?php

declare(strict_types=1);

use App\Domain\Catalogue\Seo\SitemapGenerator;
use Lunar\Models\Product;
use Tests\Support\SearchIndex;

beforeEach(function (): void {
    // The sitemap's brand pages come from BrandDirectory, which reads product counts from the search index.
    SearchIndex::use();
});

it('serves a sitemap listing the home page and every published product, with no account or cart URLs', function (): void {
    $response = $this->get('/sitemap.xml')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/xml');

    $xml = $response->getContent();

    expect($xml)->toContain('<urlset')
        ->toContain('<loc>'.htmlspecialchars(route('home'), ENT_XML1).'</loc>')
        ->toContain('<loc>'.htmlspecialchars(route('shop'), ENT_XML1).'</loc>')
        ->not->toContain(url('/account'))
        ->not->toContain(url('/cart'))
        ->not->toContain(url('/checkout'))
        ->not->toContain('/admin');

    $product = Product::query()->where('status', 'published')->whereHas('defaultUrl')->with('defaultUrl')->first();

    expect($product)->not->toBeNull();
    expect($xml)->toContain('<loc>'.htmlspecialchars(route('product', $product->defaultUrl->slug), ENT_XML1).'</loc>');
});

it('leaves a draft product out of the generator (the route caches the result for an hour)', function (): void {
    $product = Product::query()->where('status', 'published')->whereHas('defaultUrl')->with('defaultUrl')->first();
    $product->update(['status' => 'draft']);

    $xml = app(SitemapGenerator::class)->toXml();

    expect($xml)->not->toContain(route('product', $product->defaultUrl->slug));
});

it('parses as valid XML', function (): void {
    $xml = $this->get('/sitemap.xml')->getContent();

    libxml_use_internal_errors(true);
    $parsed = simplexml_load_string($xml);

    expect($parsed)->not->toBeFalse()
        ->and(libxml_get_errors())->toBeEmpty();
});

it('points robots.txt at the sitemap', function (): void {
    expect((string) file_get_contents(public_path('robots.txt')))->toContain('Sitemap: https://frontlinesafetygear.com/sitemap.xml');
});
