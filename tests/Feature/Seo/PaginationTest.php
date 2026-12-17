<?php

declare(strict_types=1);

use App\Livewire\Catalogue\CategoryListing;
use Livewire\Livewire;
use Lunar\Models\Collection;
use Tests\Support\SearchIndex;
use Tests\Support\SeoEnvironment;

beforeEach(function (): void {
    SearchIndex::use();
    // The fixture catalogue is too small for a second page of 40: one product a page gives it several.
    config()->set('store.listing_per_page', 1);
});

it('answers 404 for a page past the last one, on every kind of listing', function (string $url): void {
    $this->get($url)->assertNotFound();
})->with([
    'category' => ['/shop/safety-footwear?page=99'],
    'category, just past the end' => ['/shop/safety-footwear?page=9'],
    'brand' => ['/brands/amblers?page=3'],
    'search' => ['/search?q=boots&page=99'],
    'search with no term' => ['/search?page=99'],
]);

it('keeps the 404 out of the index in production', function (): void {
    SeoEnvironment::production();

    $this->get('/shop/safety-footwear?page=99')->assertNotFound()->assertSee(SeoEnvironment::NOINDEX_FOLLOW, false);
});

it('still serves the last page, and page 1 of a listing with nothing on it', function (): void {
    $this->get('/brands/amblers?page=2')->assertOk();
    $this->get('/brands/amblers?page=1')->assertOk();
    $this->get('/shop/safety-footwear?brand[0]=Centek')->assertOk();
    $this->get('/search?q=zzzznothingmatchesthis')->assertOk();
});

it('answers 404 for page 2 of a listing with no results', function (): void {
    $this->get('/search?q=zzzznothingmatchesthis&page=2')->assertNotFound();
});

it('does not turn a Livewire update into a 404 when the page is out of range', function (): void {
    $collection = Collection::query()->whereHas('urls', fn ($query) => $query->where('slug', 'safety-footwear'))->first()
        ?? Collection::query()->firstOrFail();

    Livewire::test(CategoryListing::class, ['collectionId' => $collection->id])
        ->set('page', 99)
        ->assertSet('page', 99);
});
