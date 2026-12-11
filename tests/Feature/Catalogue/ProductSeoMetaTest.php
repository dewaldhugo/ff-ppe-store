<?php

declare(strict_types=1);

use App\Domain\Catalogue\Seo\ProductMetaTags;
use App\Models\ProductSeoMeta;
use Illuminate\Support\Facades\Artisan;
use Lunar\Models\Product;

it('gives every product without a row a generated meta title and description', function (): void {
    expect(ProductSeoMeta::count())->toBe(0);

    Artisan::call('catalogue:generate-seo-meta');

    expect(ProductSeoMeta::count())->toBe(Product::query()->count());

    $product = Product::query()->whereHas('defaultUrl')->with('brand')->first();
    $row = ProductSeoMeta::query()->where('product_id', $product->id)->sole();

    expect($row->generated_title)->toBe(app(ProductMetaTags::class)->generateTitle($product))
        ->and($row->meta_title)->toBeNull()
        ->and($row->meta_description)->toBeNull();
});

it('leaves an existing row alone on a second run, even when it has been given an override', function (): void {
    Artisan::call('catalogue:generate-seo-meta');

    $product = Product::query()->first();
    $row = ProductSeoMeta::query()->where('product_id', $product->id)->sole();
    $row->update(['meta_title' => 'A hand-written title']);

    $countBefore = ProductSeoMeta::query()->count();
    Artisan::call('catalogue:generate-seo-meta');

    expect(ProductSeoMeta::query()->count())->toBe($countBefore)
        ->and($row->fresh()->meta_title)->toBe('A hand-written title');
});

it('uses the override once one is set, instead of the generated tags', function (): void {
    $product = Product::query()->with('brand')->first();

    ProductSeoMeta::query()->create([
        'product_id' => $product->id,
        'generated_title' => 'Generated title',
        'generated_description' => 'Generated description.',
        'meta_title' => 'Hand-picked title',
        'meta_description' => 'Hand-picked description.',
    ]);

    $resolved = app(ProductMetaTags::class)->resolve($product);

    expect($resolved)->toBe(['title' => 'Hand-picked title', 'description' => 'Hand-picked description.']);
});

it('falls back to the generated tags for a product with no row at all', function (): void {
    $product = Product::query()->whereHas('defaultUrl')->with('brand')->first();

    $resolved = app(ProductMetaTags::class)->resolve($product);

    expect($resolved)->toBe([
        'title' => app(ProductMetaTags::class)->generateTitle($product),
        'description' => app(ProductMetaTags::class)->generateDescription($product),
    ]);
});

it('flags a product with no short description for review', function (): void {
    $product = Product::query()->with('brand')->first();

    $title = app(ProductMetaTags::class)->generateTitle($product);
    $evaluation = app(ProductMetaTags::class)->evaluate($product, $title, null);

    expect($evaluation)->toBe(['needsReview' => true, 'reason' => 'no_description']);
});

it('does not flag a product whose generated title and description are a sensible length', function (): void {
    $product = Product::query()->with('brand')->first();

    $title = app(ProductMetaTags::class)->generateTitle($product);
    $description = app(ProductMetaTags::class)->generateDescription($product);
    $evaluation = app(ProductMetaTags::class)->evaluate($product, $title, $description);

    expect($evaluation)->toBe(['needsReview' => false, 'reason' => null]);
});
