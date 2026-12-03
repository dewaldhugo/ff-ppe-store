<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Pipelines;

use App\Domain\Pricing\CustomerPrices;
use Closure;
use Lunar\DataTypes\Price;
use Lunar\Models\CartLine;
use Lunar\Models\Contracts\CartLine as CartLineContract;
use Lunar\Models\ProductVariant;

/**
 * A cart line step, straight after Lunar's GetUnitPrice (config/lunar/cart.php): when the cart's customer has an agreed price for the
 * line's product (admin: Client prices), the unit price is that price, ex VAT, and the unit price with tax is worked out from it with
 * the variant's own tax class. The cart, the mini cart, the totals and the order are all made from the unit price, so this is the one place
 * the agreed price becomes a charge. It follows the cart's own customer, not whoever is signed in, so it also holds when an order is
 * completed away from the customer's session.
 */
final class ApplyCustomerPrice
{
    public function __construct(private readonly CustomerPrices $customerPrices) {}

    /**
     * @param  Closure(CartLineContract): mixed  $next
     */
    public function handle(CartLineContract $cartLine, Closure $next): mixed
    {
        /** @var CartLine $cartLine */
        $purchasable = $cartLine->purchasable;
        $cart = $cartLine->cart;

        if (! $purchasable instanceof ProductVariant || $cart === null) {
            return $next($cartLine);
        }

        $customerIds = $cart->customer !== null
            ? [$cart->customer->id]
            : $this->customerPrices->customerIdsOf($cart->user);

        $agreed = $this->customerPrices->forVariant($customerIds, $purchasable);

        if ($agreed === null) {
            return $next($cartLine);
        }

        $price = $this->customerPrices->priceFor($purchasable, $agreed, (int) $cart->currency_id);

        $cartLine->unitPrice = new Price($agreed, $cart->currency, $purchasable->getUnitQuantity());
        $cartLine->unitPriceInclTax = new Price($price->priceIncTax($cart->taxZone)->value, $cart->currency, $purchasable->getUnitQuantity());

        return $next($cartLine);
    }
}
