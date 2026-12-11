<?php

declare(strict_types=1);

use Tests\Support\SearchIndex;

beforeEach(function (): void {
    // The 404 page's category grid reads product counts from the search index.
    SearchIndex::use();
});

it('shows a custom 404 page with a search box and category links for an unknown URL', function (): void {
    $response = $this->get('/this-page-does-not-exist')->assertNotFound();
    $html = $response->getContent();

    $response->assertSee("We can't find that page");

    expect($html)->toContain('<meta name="robots" content="noindex">')
        // The shared header's search box.
        ->toContain('role="search"')
        // A way back into the catalogue.
        ->toContain(route('shop'))
        ->toContain('data-category-grid');
});

it('also shows the custom 404 page for an unknown product, category or brand slug', function (): void {
    $this->get(route('product', 'no-such-product'))->assertNotFound()->assertSee("We can't find that page");
    $this->get(url('/shop/no-such-category'))->assertNotFound()->assertSee("We can't find that page");
    $this->get(url('/brands/no-such-brand'))->assertNotFound()->assertSee("We can't find that page");
});
