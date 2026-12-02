<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Catalogue\Brands\BrandCategories;
use App\Domain\Catalogue\Brands\BrandDirectory;
use App\Domain\Catalogue\Brands\BrandTile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;

/**
 * /brands: every brand with products, as logo tiles. Customers pick one or
 * more and go to /brands/{slugs}.
 *
 * The page has a row of the most popular brands, then every brand in A to Z
 * groups with a jump bar, and filter chips by top-level category.
 */
final class BrandIndexController extends Controller
{
    /** Tiles in the "Popular brands" row. */
    public const int FEATURED = 10;

    public function __invoke(BrandDirectory $directory, BrandCategories $categories): View
    {
        $tiles = $directory->withProducts();
        $map = $categories->map();

        $categoryKeys = [];

        foreach ($tiles as $tile) {
            $categoryKeys[$tile->slug] = BrandCategories::keysFor($tile->memberNames, $map['byBrandName']);
        }

        return view('pages.brands', [
            'tiles' => $tiles,
            'featured' => array_slice($tiles, 0, self::FEATURED),
            'groups' => $this->groups($tiles),
            'categories' => $map['categories'],
            'categoryKeys' => $categoryKeys,
            'productTotal' => array_sum(array_map(fn (BrandTile $tile): int => $tile->productCount, $tiles)),
        ]);
    }

    /**
     * Every tile in A to Z groups: a letter for names that start with one (accents folded, Bollé is B), `#` for the rest.
     *
     * @param  list<BrandTile>  $tiles
     * @return array<string, list<BrandTile>>
     */
    private function groups(array $tiles): array
    {
        usort($tiles, fn (BrandTile $a, BrandTile $b): int => strnatcasecmp($a->name, $b->name));

        $groups = [];

        foreach ($tiles as $tile) {
            $first = Str::upper(Str::substr(Str::ascii($tile->name), 0, 1));
            $groups[preg_match('/^[A-Z]$/', $first) === 1 ? $first : '#'][] = $tile;
        }

        // Letters in order, the `#` group (names that start with a digit) last.
        uksort($groups, fn (string $a, string $b): int => $a === '#' ? 1 : ($b === '#' ? -1 : strcmp($a, $b)));

        return $groups;
    }
}
