<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Models\CustomerProductPrice;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Lunar\Models\Price;
use Lunar\Models\ProductVariant;

/**
 * The prices agreed for a customer (admin: Client prices). One price for each product, used for every variant of it, in place of the
 * listing price. The overrides of a customer are read once for the request (the service is scoped), so a listing of many cards
 * costs one query. Both places that price a purchasable use it: PriceDisplay (the product page, the cards, the quick order list) and the cart
 * line pipeline step ApplyCustomerPrice (the unit price the cart, the mini cart and the order are made from).
 */
final class CustomerPrices
{
    /** @var array<string, array<int, int>> Pence by product id, for a set of customer ids. */
    private array $loaded = [];

    /**
     * The override in pence for a variant's product, or null when the customers have none.
     *
     * @param  iterable<int>  $customerIds
     */
    public function forVariant(iterable $customerIds, ProductVariant $variant): ?int
    {
        return $this->forProduct($customerIds, (int) $variant->product_id);
    }

    /**
     * @param  iterable<int>  $customerIds
     */
    public function forProduct(iterable $customerIds, int $productId): ?int
    {
        return $this->all($customerIds)[$productId] ?? null;
    }

    /**
     * The customer ids behind a signed-in user (a user has a Lunar customer, registration creates one).
     *
     * @return list<int>
     */
    public function customerIdsOf(?Authenticatable $user): array
    {
        if ($user === null || ! method_exists($user, 'customers')) {
            return [];
        }

        return $user->customers->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * A price row for the override, built the way Lunar builds a matched price, so tax and formatting work on it as on any other.
     */
    public function priceFor(ProductVariant $variant, int $pence, int $currencyId, ?int $comparePence = null): Price
    {
        $price = new Price([
            'price' => $pence,
            'compare_price' => $comparePence,
            'currency_id' => $currencyId,
            'min_quantity' => 1,
        ]);

        $price->setRelation('priceable', $variant);

        return $price;
    }

    /**
     * @param  iterable<int>  $customerIds
     * @return array<int, int>
     */
    private function all(iterable $customerIds): array
    {
        $ids = Collection::make($customerIds)->map(fn ($id): int => (int) $id)->unique()->sort()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $key = $ids->implode(',');

        return $this->loaded[$key] ??= CustomerProductPrice::query()
            ->whereIn('customer_id', $ids->all())
            ->orderBy('customer_id')
            ->pluck('price', 'product_id')
            ->map(fn ($price): int => (int) $price)
            ->all();
    }
}
