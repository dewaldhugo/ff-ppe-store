<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Brands;

use App\Domain\Catalogue\Menu\CategoryMenu;
use App\Domain\Catalogue\Search\CatalogueSearch;
use App\Domain\Catalogue\Search\ListingQuery;
use Illuminate\Support\Facades\Cache;

/**
 * Which top-level categories each brand sells in, for the filter chips on /brands.
 *
 * Worked out from the search index, one brand facet per top-level category (the
 * same source as every other product figure), so nothing is configured by hand:
 * a new category or a brand that starts selling in another one appears on its own.
 * Cached for ten minutes. A search outage gives no chips rather than a broken page.
 */
final class BrandCategories
{
    public const string CACHE_KEY = 'storefront.brand_categories.v1';

    public function __construct(
        private readonly CategoryMenu $menu,
        private readonly CatalogueSearch $search,
    ) {}

    /**
     * @return array{categories: list<array{key: string, name: string}>, byBrandName: array<string, list<string>>}
     */
    public function map(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, now()->addMinutes(10), fn (): array => $this->build());
        } catch (\Throwable $e) {
            report($e);

            return ['categories' => [], 'byBrandName' => []];
        }
    }

    /**
     * The category keys a tile sells in, in the order of the chips.
     *
     * @param  list<string>  $memberNames  Lunar brand names of the tile.
     * @param  array<string, list<string>>  $byBrandName
     * @return list<string>
     */
    public static function keysFor(array $memberNames, array $byBrandName): array
    {
        $keys = [];

        foreach ($memberNames as $name) {
            foreach ($byBrandName[$name] ?? [] as $key) {
                $keys[$key] = true;
            }
        }

        return array_keys($keys);
    }

    /**
     * @return array{categories: list<array{key: string, name: string}>, byBrandName: array<string, list<string>>}
     */
    private function build(): array
    {
        $categories = [];
        $byBrandName = [];

        foreach ($this->menu->tree() as $category) {
            $key = (string) ($category['handle'] ?? $category['id']);
            $found = false;

            foreach ($this->search->search(new ListingQuery(collectionId: $category['id'], perPage: 1))->facets['brand'] ?? [] as $value) {
                if ($value->count > 0) {
                    $byBrandName[$value->value][] = $key;
                    $found = true;
                }
            }

            if ($found) {
                $categories[] = ['key' => $key, 'name' => (string) $category['name']];
            }
        }

        return ['categories' => $categories, 'byBrandName' => $byBrandName];
    }
}
