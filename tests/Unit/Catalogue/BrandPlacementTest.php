<?php

declare(strict_types=1);

use App\Domain\Catalogue\Brands\BrandDirectory;
use App\Domain\Catalogue\Brands\BrandTile;

function brandTiles(string ...$slugs): array
{
    return array_map(fn (string $slug): BrandTile => new BrandTile($slug, ucfirst($slug), [$slug], null, null, 1), $slugs);
}

function brandSlugs(array $tiles): array
{
    return array_map(fn (BrandTile $tile): string => $tile->slug, $tiles);
}

it('moves Stanley to sit directly after Safety Jogger, from further down or further up the list', function (): void {
    expect(brandSlugs(BrandDirectory::placeAfter(brandTiles('a', 'safety-jogger', 'b', 'c', 'stanley', 'd'), 'stanley', 'safety-jogger')))
        ->toBe(['a', 'safety-jogger', 'stanley', 'b', 'c', 'd'])
        ->and(brandSlugs(BrandDirectory::placeAfter(brandTiles('stanley', 'a', 'b', 'safety-jogger', 'c'), 'stanley', 'safety-jogger')))
        ->toBe(['a', 'b', 'safety-jogger', 'stanley', 'c']);
});

it('leaves the order alone when Stanley or Safety Jogger is missing or already in place', function (): void {
    expect(brandSlugs(BrandDirectory::placeAfter(brandTiles('a', 'stanley', 'b'), 'stanley', 'safety-jogger')))->toBe(['a', 'stanley', 'b'])
        ->and(brandSlugs(BrandDirectory::placeAfter(brandTiles('a', 'safety-jogger', 'b'), 'stanley', 'safety-jogger')))->toBe(['a', 'safety-jogger', 'b'])
        ->and(brandSlugs(BrandDirectory::placeAfter(brandTiles('safety-jogger', 'stanley', 'b'), 'stanley', 'safety-jogger')))->toBe(['safety-jogger', 'stanley', 'b']);
});

it('can place Portwest after Stanley, or after Safety Jogger when Stanley has no products', function (): void {
    $withStanley = BrandDirectory::placeAfter(BrandDirectory::placeAfter(brandTiles('a', 'portwest', 'safety-jogger', 'b', 'stanley'), 'stanley', 'safety-jogger'), 'portwest', 'stanley');
    $withoutStanley = BrandDirectory::placeAfter(brandTiles('a', 'portwest', 'safety-jogger', 'b'), 'portwest', 'safety-jogger');

    expect(brandSlugs($withStanley))->toBe(['a', 'safety-jogger', 'stanley', 'portwest', 'b'])
        ->and(brandSlugs($withoutStanley))->toBe(['a', 'safety-jogger', 'portwest', 'b']);
});
