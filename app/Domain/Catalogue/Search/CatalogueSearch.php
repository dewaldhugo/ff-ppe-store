<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Search;

use App\Domain\Catalogue\Options\GarmentSizes;
use Lunar\Models\Product;
use Meilisearch\Client;
use Meilisearch\Contracts\SearchQuery;

/**
 * The only way listings and facets are queried. Talks to Meilisearch
 * directly; nothing here filters through Eloquent.
 *
 * Facets are OR within a facet and AND across facets. Counts are
 * disjunctive: a facet's counts are calculated with that facet's own
 * selection removed, so the customer sees what picking another value would
 * give. Everything is sent in one multi-search request.
 */
final class CatalogueSearch
{
    private const string PRICE = '__price';

    public function __construct(private readonly Client $client) {}

    public function search(ListingQuery $query): ListingResult
    {
        $index = (new Product)->searchableAs();
        $priceField = ListingQuery::PRICE_FIELD;

        // The page of results, with counts for every facet. Counts for
        // facets that have a selection are replaced below.
        $main = (new SearchQuery)
            ->setIndexUid($index)
            ->setQuery($query->term)
            ->setFilter($this->filters($query))
            ->setFacets([...array_values(ListingQuery::FACETS), $priceField])
            ->setSort($query->sort->expressions())
            ->setAttributesToRetrieve(['id']);

        // A shuffled listing needs every matching ID, to put them in the visit's random order and take the page
        // from that (ShuffledOrder). Any other listing asks Meilisearch for the page.
        $shuffles = $query->shuffles();

        if ($shuffles) {
            $main->setLimit(IndexSettings::MAX_TOTAL_HITS);
        } else {
            $main->setHitsPerPage($query->perPage)->setPage($query->page);
        }

        $requests = [$main];
        $requestFor = [];

        foreach (ListingQuery::FACETS as $name => $field) {
            if ($query->selected($name) === []) {
                continue;
            }

            $requestFor[count($requests)] = $name;
            $requests[] = $this->countQuery($index, $query, $field, except: $name);
        }

        if ($query->hasPriceRange()) {
            $requestFor[count($requests)] = self::PRICE;
            $requests[] = $this->countQuery($index, $query, $priceField, except: self::PRICE);
        }

        $responses = $this->client->multiSearch($requests)['results'];

        $distribution = $responses[0]['facetDistribution'] ?? [];
        $priceStats = $responses[0]['facetStats'][$priceField] ?? null;

        foreach ($requestFor as $position => $name) {
            if ($name === self::PRICE) {
                $priceStats = $responses[$position]['facetStats'][$priceField] ?? null;

                continue;
            }

            $field = ListingQuery::FACETS[$name];
            $distribution[$field] = $responses[$position]['facetDistribution'][$field] ?? [];
        }

        $facets = [];

        foreach (ListingQuery::FACETS as $name => $field) {
            $facets[$name] = $this->facetValues($name, $distribution[$field] ?? [], $query->selected($name));
        }

        $ids = array_map(fn (array $hit): int => (int) $hit['id'], $responses[0]['hits']);

        if ($shuffles) {
            $ids = ShuffledOrder::sort($ids, (int) $query->shuffleSeed);
            $total = count($ids);
            $lastPage = max(1, (int) ceil($total / $query->perPage));

            return new ListingResult(
                productIds: array_slice($ids, ($query->page - 1) * $query->perPage, $query->perPage),
                total: $total,
                page: $query->page,
                perPage: $query->perPage,
                lastPage: $lastPage,
                facets: $facets,
                priceFloor: $priceStats === null ? null : (int) $priceStats['min'],
                priceCeiling: $priceStats === null ? null : (int) $priceStats['max'],
            );
        }

        return new ListingResult(
            productIds: $ids,
            total: (int) ($responses[0]['totalHits'] ?? 0),
            page: (int) ($responses[0]['page'] ?? $query->page),
            perPage: $query->perPage,
            lastPage: max(1, (int) ($responses[0]['totalPages'] ?? 1)),
            facets: $facets,
            priceFloor: $priceStats === null ? null : (int) $priceStats['min'],
            priceCeiling: $priceStats === null ? null : (int) $priceStats['max'],
        );
    }

    /**
     * The in-stock published products a product's related products are chosen from (RelatedProductIds), with the
     * attributes they are compared on. One request, no facets.
     *
     * The pool is everything under `$rootId` (a top-level category: a product's collections include their ancestors in
     * the index) that is in `$categoryId` or shares one of the safety classes, features, standards or toe cap: the
     * pool stays small, and it holds no product with nothing in common. The viewed product is not left out here (the
     * index cannot filter on the product id); the caller drops it.
     *
     * @param  list<string>  $safetyClasses
     * @param  list<string>  $features
     * @param  list<string>  $standards
     * @return list<array{id: int, brand: ?string, safety_class: ?string, standards: list<string>, features: list<string>, toecap: ?string, cut: ?string, gender: ?string, industries: list<string>, collection_ids: list<int>}>
     */
    public function relatedCandidates(
        int $rootId,
        int $categoryId,
        array $safetyClasses = [],
        array $features = [],
        array $standards = [],
        ?string $toecap = null,
        int $limit = 200,
    ): array {
        $shares = ['collection_ids = '.$categoryId];

        foreach ([['safety_class', $safetyClasses], ['features', $features], ['standards', $standards], ['toecap', $toecap === null ? [] : [$toecap]]] as [$field, $values]) {
            if ($values !== []) {
                $shares[] = $this->in($field, $values);
            }
        }

        $response = $this->client->index((new Product)->searchableAs())->search('', [
            'filter' => [...$this->filters(new ListingQuery(collectionId: $rootId, inStockOnly: true)), '('.implode(' OR ', $shares).')'],
            'attributesToRetrieve' => ['id', 'brand', 'safety_class', 'standards', 'features', 'toecap', 'cut', 'gender', 'industries', 'collection_ids'],
            'limit' => $limit,
        ])->getRaw();

        $text = fn (mixed $value): ?string => is_string($value) && $value !== '' ? $value : null;
        $list = fn (mixed $value): array => is_array($value) ? array_values(array_filter(array_map(strval(...), array_filter($value, is_scalar(...))))) : [];

        return array_map(fn (array $hit): array => [
            'id' => (int) $hit['id'],
            'brand' => $text($hit['brand'] ?? null),
            'safety_class' => $text($hit['safety_class'] ?? null),
            'standards' => $list($hit['standards'] ?? null),
            'features' => $list($hit['features'] ?? null),
            'toecap' => $text($hit['toecap'] ?? null),
            'cut' => $text($hit['cut'] ?? null),
            'gender' => $text($hit['gender'] ?? null),
            'industries' => $list($hit['industries'] ?? null),
            'collection_ids' => array_map(intval(...), $list($hit['collection_ids'] ?? null)),
        ], $response['hits'] ?? []);
    }

    /**
     * Published products per collection id. A product counts towards its
     * collections and all their ancestors (the index stores both).
     *
     * @return array<int, int>
     */
    public function collectionCounts(): array
    {
        $response = $this->client->index((new Product)->searchableAs())->search('', [
            'filter' => $this->filters(new ListingQuery),
            'facets' => ['collection_ids'],
            'limit' => 0,
        ])->getRaw();

        $counts = [];

        foreach ($response['facetDistribution']['collection_ids'] ?? [] as $id => $count) {
            $counts[(int) $id] = (int) $count;
        }

        return $counts;
    }

    /**
     * A query that returns no hits, only the distribution of one field,
     * with one facet's (or the price range's) own filter left out.
     */
    private function countQuery(string $index, ListingQuery $query, string $field, string $except): SearchQuery
    {
        return (new SearchQuery)
            ->setIndexUid($index)
            ->setQuery($query->term)
            ->setFilter($this->filters($query, $except))
            ->setFacets([$field])
            ->setLimit(0);
    }

    /**
     * Meilisearch filter expressions, ANDed together.
     *
     * @return list<string>
     */
    private function filters(ListingQuery $query, ?string $except = null): array
    {
        // scout.soft_delete keeps a deleted product in the index, flagged
        // __soft_deleted = 1 with its old status, so both conditions are needed.
        $filters = ['status = "published"', '__soft_deleted = 0'];

        if ($query->collectionId !== null) {
            $filters[] = 'collection_ids = '.$query->collectionId;
        }

        // A brand page (/brands/{slugs}). Always applied, including to the
        // brand facet's own counts: the page is about these brands only.
        if ($query->brandScope !== null) {
            $filters[] = $this->in('brand', $query->brandScope === [] ? [''] : $query->brandScope);
        }

        if ($query->inStockOnly) {
            $filters[] = 'in_stock = true';
        }

        if ($except !== self::PRICE) {
            $priceField = ListingQuery::PRICE_FIELD;

            if ($query->priceMin !== null) {
                $filters[] = "{$priceField} >= {$query->priceMin}";
            }

            if ($query->priceMax !== null) {
                $filters[] = "{$priceField} <= {$query->priceMax}";
            }
        }

        foreach (ListingQuery::FACETS as $name => $field) {
            $values = $query->selected($name);

            if ($values !== [] && $name !== $except) {
                $filters[] = $this->in($field, $values);
            }
        }

        // With both a colour and a size chosen, the product must have that
        // exact combination in stock, not just the colour in some size and
        // the size in some other colour.
        $colours = $query->selected('colour');
        $sizes = $query->selected('size');

        if ($colours !== [] && $sizes !== [] && $except !== 'colour' && $except !== 'size') {
            $pairs = [];

            foreach ($colours as $colour) {
                foreach ($sizes as $size) {
                    $pairs[] = IndexSettings::variantPair($colour, $size);
                }
            }

            $filters[] = $this->in('variants_in_stock', $pairs);
        }

        return $filters;
    }

    /**
     * @param  list<string>  $values
     */
    private function in(string $field, array $values): string
    {
        $quoted = array_map(
            fn (string $value): string => '"'.addcslashes($value, '"\\').'"',
            $values,
        );

        return $field.' IN ['.implode(', ', $quoted).']';
    }

    /**
     * @param  array<string, int>  $distribution
     * @param  list<string>  $selected
     * @return list<FacetValue>
     */
    private function facetValues(string $facet, array $distribution, array $selected): array
    {
        // A selected value stays visible even when nothing matches it any
        // more, so the customer can untick it.
        foreach ($selected as $value) {
            $distribution[$value] ??= 0;
        }

        $values = array_map(strval(...), array_keys($distribution));

        if ($facet === 'size') {
            // Shoe sizes are plain numbers (`10`, `3.5`); garment sizes mix
            // the alphabetic scale, waist and chest measurements, and
            // vendor wording GarmentSizes does not recognise. A value that
            // is not a number sorts by GarmentSizes::sort() instead, so a
            // listing with both kinds still orders sensibly.
            $rank = fn (string $value): float => is_numeric($value) ? (float) $value : GarmentSizes::sort($value);
            usort($values, fn (string $a, string $b): int => $rank($a) <=> $rank($b));
        } else {
            sort($values, SORT_NATURAL | SORT_FLAG_CASE);
        }

        return array_map(
            fn (string $value): FacetValue => new FacetValue($value, (int) $distribution[$value], in_array($value, $selected, true)),
            $values,
        );
    }
}
