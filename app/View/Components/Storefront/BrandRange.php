<?php

declare(strict_types=1);

namespace App\View\Components\Storefront;

use App\Domain\Catalogue\Search\CatalogueSearch;
use App\Domain\Catalogue\Search\ListingQuery;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use Lunar\Models\Product;
use Throwable;

/**
 * Every published product of one Lunar brand, as the cards of the listings, for a brand's own landing page (/tiger-grip).
 * The ids come from the search index through CatalogueSearch like every listing; the page is left without products, and the
 * error reported, when the index cannot be reached.
 */
final class BrandRange extends Component
{
    /** More than any one brand has: the page shows them all, with no paging. */
    private const int LIMIT = 100;

    public function __construct(public readonly string $brand, private readonly CatalogueSearch $search) {}

    public function render(): View
    {
        return view('components.storefront.brand-range', ['products' => $this->products()]);
    }

    /**
     * @return list<Product>
     */
    private function products(): array
    {
        try {
            $ids = $this->search->search(new ListingQuery(brandScope: [$this->brand], perPage: self::LIMIT))->productIds;
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $products = Product::query()
            ->whereIn('id', $ids)
            ->with(['brand', 'defaultUrl', 'thumbnail', 'variants.prices', 'variants.values.option'])
            ->get()
            ->keyBy('id');

        return array_values(array_filter(array_map(fn (int $id): ?Product => $products[$id] ?? null, $ids)));
    }
}
