<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Home;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Lunar\Models\Order;
use Lunar\Models\OrderLine;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

/**
 * The products of the home page "Best sellers" section: the published products with the most units on placed orders that did not fail or get cancelled (every
 * variant of a product counts towards it), best first. Only products that can be shown (an image and a priced variant, like the
 * Featured products). While the shop has fewer sold products than the section holds, the rest is filled with other products that
 * can be shown, after the ones that have sold, so the section stays full: it is a row of what the shop sells most, not a claim
 * about every place in it.
 */
final class HomeBestSellers
{
    /** Two rows of six at the largest breakpoints (lg and up), three rows of two on a phone, four rows of three on a tablet. */
    public const int COUNT = 12;

    /**
     * @return Collection<int, Product>
     */
    public function pick(int $count = self::COUNT): Collection
    {
        $sold = $this->soldProductIds();

        $products = $this->shown(Product::query()->whereKey($sold))->get()
            ->sortBy(fn (Product $product): int => (int) array_search($product->getKey(), $sold, true))
            ->take($count)
            ->values();

        if ($products->count() >= $count) {
            return new Collection($products->all());
        }

        $fill = $this->shown(Product::query()->whereNotIn('id', $products->modelKeys()))
            ->orderBy('id')
            ->limit($count - $products->count())
            ->get();

        return new Collection($products->concat($fill)->all());
    }

    /**
     * Product ids by units sold on placed orders, most first.
     *
     * @return list<int>
     */
    private function soldProductIds(): array
    {
        $lines = (new OrderLine)->getTable();
        $orders = (new Order)->getTable();
        $variants = (new ProductVariant)->getTable();

        return DB::table($lines.' as l')
            ->join($orders.' as o', 'o.id', '=', 'l.order_id')
            ->join($variants.' as v', 'v.id', '=', 'l.purchasable_id')
            ->whereNotNull('o.placed_at')
            ->whereNotIn('o.status', ['failed', 'cancelled'])
            ->where('l.type', 'physical')
            ->groupBy('v.product_id')
            ->orderByRaw('sum(l.quantity) desc')
            ->orderBy('v.product_id')
            ->limit(200)
            ->pluck('v.product_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<Product>  $query
     * @return \Illuminate\Database\Eloquent\Builder<Product>
     */
    private function shown($query)
    {
        return $query
            ->where('status', 'published')
            ->whereHas('media', fn ($media) => $media->where('collection_name', (string) config('lunar.media.collection')))
            ->whereHas('variants.prices')
            ->with(['brand', 'defaultUrl', 'thumbnail', 'variants.prices', 'variants.values.option']);
    }
}
