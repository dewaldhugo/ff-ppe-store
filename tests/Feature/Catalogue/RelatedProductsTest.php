<?php

declare(strict_types=1);

use App\Domain\Catalogue\Related\RelatedProductIds;
use App\Domain\Catalogue\Search\CatalogueSearch;
use Database\Seeders\FixtureCatalogueSeeder;
use Lunar\Models\Product;
use Meilisearch\Client;
use Tests\Support\SearchIndex;

/*
 * What the product page offers as "Related products" (RelatedProductIds): products that share the viewed product's
 * safety class, features and standards, then its category, with the brands spread. The test products live in two
 * categories no other fixture uses (Safety Wellingtons, Safety Trainers), have codes the base catalogue does not use,
 * and are taken out of the search index again afterwards.
 */

/**
 * @param  array<string, mixed>  $attributes  Safety class, features, standards, toe cap, cut, gender, industries.
 * @return array<string, mixed>
 */
function relatedFixtureProduct(string $name, string $brand, string $collection, array $attributes = [], int $stock = 5, string $status = 'published'): array
{
    static $number = 940000;
    $number++;

    return [
        'vendor_code' => 'SJ',
        'vendor_product_id' => (string) $number,
        'product_type' => 'safety-footwear',
        'status' => $status,
        'brand' => $brand,
        'collections' => [$collection],
        'ranges' => [],
        'attributes' => [
            'name' => $name,
            'title' => $name,
            'short_description' => null,
            'description' => null,
            'key_points' => [],
            'safety_class' => null,
            'features' => [],
            'standards' => [],
            'toecap' => null,
            'midsole' => null,
            'outsole' => null,
            'upper' => null,
            'lining' => null,
            'cut' => null,
            'fastening' => null,
            'industries' => [],
            'gender' => null,
            'country_of_origin' => 'CN',
            'video_url' => null,
            'certificates' => [],
            ...$attributes,
        ],
        'meta' => ['commodity_code' => null, 'related_vendor_product_ids' => []],
        'colours' => [['name' => 'Black', 'hex' => '000000']],
        'variants' => [[
            'sku' => 'SJ-T'.$number,
            'ean' => null,
            'colour' => 'Black',
            'shoe_size' => '9',
            'eu_size' => '43',
            'stock' => $stock,
            'price' => 5000,
            'compare_price' => null,
            'cost_price' => 3000,
            'tax_class' => 'standard',
            'weight_kg' => null,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
            'meta' => ['vendor_sku' => 'T'.$number, 'vendor_product_name' => $name, 'vendor_colour' => 'black', 'vendor_size' => '43'],
        ]],
    ];
}

/** The product with this name. */
function relatedProduct(string $name): Product
{
    return Product::query()->get()->first(fn (Product $product): bool => $product->translateAttribute('name') === $name)
        ?? throw new RuntimeException("No product named {$name}.");
}

/**
 * Names of the related products of the product with this name, in order.
 *
 * @return list<string>
 */
function relatedNames(string $of): array
{
    return array_map(
        fn (int $id): string => (string) Product::query()->findOrFail($id)->translateAttribute('name'),
        app(RelatedProductIds::class)->for(relatedProduct($of)),
    );
}

/**
 * Seeds the products, indexes them and runs the test, then takes them out of the index again (it outlives the
 * database rollback while other tests count what is in it).
 *
 * @param  list<array<string, mixed>>  $products
 */
function withRelatedCatalogue(array $products, Closure $test): void
{
    SearchIndex::use();

    $file = tempnam(sys_get_temp_dir(), 'related');
    file_put_contents($file, json_encode(['products' => $products], JSON_THROW_ON_ERROR));

    try {
        app(FixtureCatalogueSeeder::class)->run($file);
        SearchIndex::settle();

        $test();
    } finally {
        @unlink($file);

        $names = array_map(fn (array $product): string => $product['attributes']['name'], $products);
        $ids = Product::query()->get()
            ->filter(fn (Product $product): bool => in_array($product->translateAttribute('name'), $names, true))
            ->pluck('id')->all();

        app(Client::class)->index((new Product)->searchableAs())->deleteDocuments($ids);
        SearchIndex::settle();
    }
}

const RELATED_FEATURES = ['WRU', 'LG', 'SC'];

it('ranks products that share the safety class and features above ones that only share the category', function (): void {
    $shared = ['safety_class' => 'S7', 'features' => RELATED_FEATURES, 'standards' => ['EN TEST 1:2030']];

    withRelatedCatalogue([
        relatedFixtureProduct('Rel Target', 'Rel Alpha', 'safety-wellingtons', $shared),
        relatedFixtureProduct('Rel Same Category', 'Rel Beta', 'safety-wellingtons'),
        relatedFixtureProduct('Rel Some Features', 'Rel Gamma', 'safety-trainers', ['safety_class' => 'S7', 'features' => ['WRU']]),
        relatedFixtureProduct('Rel All Features', 'Rel Delta', 'safety-trainers', $shared),
    ], function (): void {
        // Every feature shared, then one of three, then the category alone.
        expect(relatedNames('Rel Target'))->toBe(['Rel All Features', 'Rel Some Features', 'Rel Same Category']);
    });
});

it('treats the leather and synthetic upper classes as the same class, and the years of a standard as the same standard', function (): void {
    withRelatedCatalogue([
        relatedFixtureProduct('Rel Target', 'Rel Alpha', 'safety-wellingtons', ['safety_class' => 'S3', 'standards' => ['EN TEST 2:2030']]),
        relatedFixtureProduct('Rel Other Year', 'Rel Beta', 'safety-trainers', ['safety_class' => 'S3L', 'standards' => ['EN TEST 2:2040']]),
        relatedFixtureProduct('Rel Other Class', 'Rel Gamma', 'safety-trainers', ['safety_class' => 'S1P', 'standards' => ['EN TEST 2:2030']]),
    ], function (): void {
        // S3L is S3 (4) and the standard family matches (2.5): ahead of S1P, which matches the standard only (2.5).
        expect(relatedNames('Rel Target'))->toBe(['Rel Other Year', 'Rel Other Class']);
    });
});

it('falls back to the category when nothing shares a feature, and offers nothing from other categories', function (): void {
    withRelatedCatalogue([
        relatedFixtureProduct('Rel Target', 'Rel Alpha', 'safety-wellingtons', ['safety_class' => 'S7', 'features' => ['WRU']]),
        relatedFixtureProduct('Rel Peer One', 'Rel Beta', 'safety-wellingtons'),
        relatedFixtureProduct('Rel Peer Two', 'Rel Gamma', 'safety-wellingtons'),
        relatedFixtureProduct('Rel Elsewhere', 'Rel Delta', 'safety-trainers'),
    ], function (): void {
        $names = relatedNames('Rel Target');

        expect($names)->toHaveCount(2)
            ->and($names)->toContain('Rel Peer One', 'Rel Peer Two')
            ->and($names)->not->toContain('Rel Elsewhere');
    });
});

it('leaves out the product itself, products with nothing in stock and products that are not published', function (): void {
    withRelatedCatalogue([
        relatedFixtureProduct('Rel Target', 'Rel Alpha', 'safety-wellingtons', ['safety_class' => 'S7']),
        relatedFixtureProduct('Rel In Stock', 'Rel Beta', 'safety-wellingtons', ['safety_class' => 'S7']),
        relatedFixtureProduct('Rel Sold Out', 'Rel Gamma', 'safety-wellingtons', ['safety_class' => 'S7'], stock: 0),
        relatedFixtureProduct('Rel Draft', 'Rel Delta', 'safety-wellingtons', ['safety_class' => 'S7'], status: 'draft'),
    ], function (): void {
        expect(relatedNames('Rel Target'))->toBe(['Rel In Stock']);
    });
});

it('spreads the brands, so one brand does not take every place while others are almost as close', function (): void {
    $shared = ['safety_class' => 'S7', 'features' => RELATED_FEATURES, 'standards' => ['EN TEST 3:2030']];

    $products = [relatedFixtureProduct('Rel Target', 'Rel Alpha', 'safety-wellingtons', $shared)];

    foreach (range(1, 5) as $number) {
        $products[] = relatedFixtureProduct("Rel Same Brand {$number}", 'Rel Alpha', 'safety-wellingtons', $shared);
    }

    foreach (range(1, 3) as $number) {
        // The same safety class, features and standard, from another category: a little less close than the first five.
        $products[] = relatedFixtureProduct("Rel Other Brand {$number}", 'Rel Beta', 'safety-trainers', $shared);
    }

    withRelatedCatalogue($products, function (): void {
        $names = relatedNames('Rel Target');
        $others = array_filter($names, fn (string $name): bool => str_starts_with($name, 'Rel Other Brand'));

        expect($names)->toHaveCount(6)
            ->and(count($others))->toBeGreaterThanOrEqual(2)
            // The closest match is still first.
            ->and($names[0])->toStartWith('Rel Same Brand');
    });
});

it('lets one brand fill every place when it is genuinely the closest match', function (): void {
    $shared = ['safety_class' => 'S7', 'features' => RELATED_FEATURES, 'standards' => ['EN TEST 4:2030'], 'cut' => 'Low'];

    $products = [relatedFixtureProduct('Rel Target', 'Rel Alpha', 'safety-wellingtons', $shared)];

    foreach (range(1, 7) as $number) {
        $products[] = relatedFixtureProduct("Rel Same Brand {$number}", 'Rel Alpha', 'safety-wellingtons', $shared);
    }

    foreach (range(1, 2) as $number) {
        $products[] = relatedFixtureProduct("Rel Other Brand {$number}", 'Rel Beta', 'safety-wellingtons');
    }

    withRelatedCatalogue($products, function (): void {
        $names = relatedNames('Rel Target');

        expect($names)->toHaveCount(6)
            ->and(array_filter($names, fn (string $name): bool => str_starts_with($name, 'Rel Other Brand')))->toBe([]);
    });
});

it('keeps the vendor links first, published only and at most three, then fills the rest by what the products share', function (): void {
    $shared = ['safety_class' => 'S7', 'features' => RELATED_FEATURES];

    withRelatedCatalogue([
        relatedFixtureProduct('Rel Target', 'Rel Alpha', 'safety-wellingtons', $shared),
        relatedFixtureProduct('Rel Link One', 'Rel Beta', 'safety-trainers'),
        relatedFixtureProduct('Rel Link Draft', 'Rel Beta', 'safety-trainers', status: 'draft'),
        relatedFixtureProduct('Rel Link Two', 'Rel Beta', 'safety-trainers'),
        relatedFixtureProduct('Rel Link Three', 'Rel Beta', 'safety-trainers'),
        relatedFixtureProduct('Rel Link Four', 'Rel Beta', 'safety-trainers'),
        relatedFixtureProduct('Rel Close Match', 'Rel Gamma', 'safety-wellingtons', $shared),
    ], function (): void {
        $target = relatedProduct('Rel Target');

        foreach (['Rel Link One', 'Rel Link Draft', 'Rel Link Two', 'Rel Link Three', 'Rel Link Four'] as $name) {
            $target->associate(relatedProduct($name), 'cross-sell');
        }

        // Three links (the draft is passed over), then the product that shares the most.
        expect(relatedNames('Rel Target'))->toBe(['Rel Link One', 'Rel Link Two', 'Rel Link Three', 'Rel Close Match']);
    });
});

it('still offers the vendor links when the search index cannot be reached', function (): void {
    app(FixtureCatalogueSeeder::class)->run(base_path('tests/Fixtures/related-products.json'));

    // The fixture's first product lists the second as related.
    $products = Product::query()->get()
        ->filter(fn (Product $product): bool => $product->translateAttribute('name') === 'Duplicate')
        ->sortBy('id')->values();

    expect($products)->toHaveCount(2);

    // Nothing is indexed (the null driver): the unreachable client is what is being tested.
    app()->instance(Client::class, new Client('http://127.0.0.1:1'));
    app()->forgetInstance(CatalogueSearch::class);

    expect(app(RelatedProductIds::class)->for($products[0]))->toBe([$products[1]->id]);
});
