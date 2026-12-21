<?php

declare(strict_types=1);

use App\Domain\Catalogue\Keys\CatalogueKeys;
use App\Domain\Catalogue\Search\CatalogueSearch;
use App\Domain\Catalogue\Search\IndexSettings;
use App\Domain\Catalogue\Search\ListingQuery;
use App\Domain\Catalogue\Search\ListingResult;
use Lunar\Models\Product;
use Meilisearch\Client;
use Tests\Support\SearchIndex;

// Browsing listings are in a random order that is the same for one visit (a seed), and "Brand: A to Z" is a sort.
// The fixture has six products under Safety Footwear. phpunit.xml turns the shuffle off for the suite; these tests
// turn it on.

beforeEach(function (): void {
    SearchIndex::use();
});

/**
 * @param  array<string, mixed>  $input
 */
function shuffled(array $input = [], bool $on = true, string $collection = 'safety-footwear'): ListingResult
{
    config()->set('store.listing_shuffle', $on);

    return app(CatalogueSearch::class)->search(ListingQuery::fromArray($input, CatalogueKeys::collection($collection)->id));
}

it('shows the same products in a different order for different seeds, and the same order for one seed', function (): void {
    $plain = shuffled(on: false)->productIds;
    $orders = collect(range(1, 12))->map(fn (int $seed): array => shuffled(['shuffle' => $seed])->productIds);

    expect($orders->every(fn (array $ids): bool => collect($ids)->sort()->values()->all() === collect($plain)->sort()->values()->all()))->toBeTrue()
        ->and($orders->unique(fn (array $ids): string => implode(',', $ids))->count())->toBeGreaterThan(1)
        ->and(shuffled(['shuffle' => 5])->productIds)->toBe(shuffled(['shuffle' => 5])->productIds);
});

it('keeps the total, the facets and the price range of the unshuffled listing', function (): void {
    $plain = shuffled(on: false);
    $mixed = shuffled(['shuffle' => 42]);

    expect($mixed->total)->toBe($plain->total)
        ->and($mixed->counts('brand'))->toBe($plain->counts('brand'))
        ->and($mixed->priceFloor)->toBe($plain->priceFloor)
        ->and($mixed->priceCeiling)->toBe($plain->priceCeiling);
});

it('pages through one shuffled order without repeating or missing a product', function (): void {
    config()->set('store.listing_per_page', 2);

    $first = shuffled(['shuffle' => 31]);
    $all = collect(range(1, $first->lastPage))->flatMap(fn (int $page): array => shuffled(['shuffle' => 31, 'page' => $page])->productIds);

    expect($first->lastPage)->toBe(3)
        ->and($first->productIds)->toHaveCount(2)
        ->and($all->all())->toHaveCount($first->total)
        ->and($all->unique()->count())->toBe($first->total)
        ->and(shuffled(['shuffle' => 31, 'page' => 4])->productIds)->toBe([]);
});

it('does not shuffle a search, another sort, or a listing with the switch off', function (): void {
    expect(shuffled(['shuffle' => 3, 'q' => 'ligero'])->productIds)->toBe(shuffled(['q' => 'ligero'], on: false)->productIds)
        ->and(shuffled(['shuffle' => 3, 'sort' => 'newest'])->productIds)->toBe(shuffled(['sort' => 'newest'], on: false)->productIds)
        ->and(shuffled(['shuffle' => 3], on: false)->productIds)->toBe(shuffled(on: false)->productIds);
});

it('sorts by brand A to Z and then by product name', function (): void {
    $products = Product::query()->with('brand')->whereIn('id', shuffled(['sort' => 'brand'])->productIds)->get()->keyBy('id');
    $ordered = collect(shuffled(['sort' => 'brand'])->productIds)->map(fn (int $id): array => [
        (string) $products[$id]->brand?->name,
        (string) $products[$id]->translateAttribute('name'),
    ])->all();

    $expected = $ordered;
    usort($expected, fn (array $a, array $b): int => [strtolower($a[0]), strtolower($a[1])] <=> [strtolower($b[0]), strtolower($b[1])]);

    expect($ordered)->toHaveCount(6)
        ->and(array_column($ordered, 0))->toBe(array_column($expected, 0))
        ->and(collect($ordered)->pluck(0)->first())->toBe('Amblers Safety');
});

it('lists Brand: A to Z in the sort drop-down, for guests too, and opens a brand sorted page', function (): void {
    $html = $this->get(route('category', 'safety-footwear'))->assertOk()->getContent();

    expect($html)->toContain('Brand: A to Z');

    $this->get(route('category', 'safety-footwear').'?sort=brand')->assertOk();
});

it('keeps the shuffle seed out of the search canonical', function (): void {
    config()->set('store.listing_shuffle', true);

    $html = $this->get(route('search', ['q' => 'boots']))->assertOk()->getContent();

    expect($html)->not->toContain('shuffle=');
});

it('makes brand and name sortable and raises the result limit above the catalogue', function (): void {
    $settings = app(Client::class)->index((new Product)->searchableAs())->getSettings();

    expect(IndexSettings::sortable())->toContain('brand', 'name')
        ->and($settings['sortableAttributes'])->toContain('brand', 'name')
        ->and($settings['pagination']['maxTotalHits'])->toBe(IndexSettings::MAX_TOTAL_HITS)
        ->and(IndexSettings::VERSION)->toBeGreaterThanOrEqual(5);
});
