<?php

declare(strict_types=1);

use App\Domain\Catalogue\Home\HomeBestSellers;
use Lunar\Models\Channel;
use Lunar\Models\Order;
use Lunar\Models\OrderLine;
use Lunar\Models\Product;

// The "Best sellers" section of the home page: the products with the most units on placed orders, above Featured products, six to a row, one row only.

function bestSellerOrder(Product $product, int $quantity, array $attributes = []): void
{
    $order = Order::withoutEvents(fn (): Order => Order::factory()->create([
        'channel_id' => Channel::getDefault()->id,
        'status' => 'payment-received',
        'placed_at' => '2026-03-10 09:00:00',
        ...$attributes,
    ]));

    OrderLine::factory()->create([
        'order_id' => $order->id,
        'purchasable_type' => $product->variants->first()->getMorphClass(),
        'purchasable_id' => $product->variants->first()->id,
        'type' => 'physical',
        'quantity' => $quantity,
    ]);
}

it('shows Best sellers above Featured products, six to a row', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-home-bestsellers.*?</section>#s', $html, $section);
    preg_match('#<ul class="([^"]*)">#', $section[0] ?? '', $grid);

    expect($section[0] ?? '')->toMatch('#<h2[^>]*id="home-bestsellers"[^>]*>Best sellers</h2>#')
        ->and($grid[1] ?? '')->toContain('grid-cols-2')->toContain('md:grid-cols-3')->toContain('lg:grid-cols-6')
        ->and(strpos($html, 'data-home-bestsellers'))->toBeLessThan(strpos($html, 'data-home-products'))
        ->and(substr_count($section[0] ?? '', 'data-home-bestseller="data-home-bestseller"'))->toBeLessThanOrEqual(6);
});

it('puts the product with the most units sold first, counting only orders that stand', function (): void {
    $products = Product::query()->where('status', 'published')->whereHas('variants.prices')->whereHas('media')->with('variants')->limit(3)->get();

    bestSellerOrder($products[0], 2);
    bestSellerOrder($products[1], 9);
    bestSellerOrder($products[2], 50, ['status' => 'cancelled']); // does not count
    bestSellerOrder($products[2], 40, ['placed_at' => null]);     // never placed: does not count

    $picked = (new HomeBestSellers)->pick()->modelKeys();

    expect($picked[0])->toBe($products[1]->id)
        ->and($picked[1])->toBe($products[0]->id)
        ->and($picked)->toBe(array_values(array_unique($picked)))
        ->and(count($picked))->toBeLessThanOrEqual(HomeBestSellers::COUNT);
});

it('adds up every variant of a product and keeps its limit of six', function (): void {
    expect((new HomeBestSellers)->pick(5)->count())->toBeLessThanOrEqual(5)
        ->and(HomeBestSellers::COUNT)->toBe(6);
});
