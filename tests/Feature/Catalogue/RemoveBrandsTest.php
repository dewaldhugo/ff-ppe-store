<?php

declare(strict_types=1);

use App\Domain\Catalogue\Brands\BrandRemover;
use Illuminate\Support\Facades\DB;
use Lunar\Models\Brand;
use Lunar\Models\Channel;
use Lunar\Models\Order;
use Lunar\Models\OrderLine;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use Tests\Support\CatalogueFactory;

/**
 * Two products of the "Test Brand" brand, with a vendor record each, and a storefront brand record for it.
 *
 * @return array{0: Product, 1: Product}
 */
function brandWithProducts(): array
{
    $first = CatalogueFactory::product('Alpha Boot', [['colour' => 'Black', 'size' => '8', 'stock' => 5], ['colour' => 'Black', 'size' => '9', 'stock' => 5]]);
    $second = CatalogueFactory::product('Beta Shoe', [['colour' => 'Navy', 'size' => '8', 'stock' => 5]]);

    $vendorId = DB::table('vendors')->value('id');

    foreach ([$first, $second] as $product) {
        DB::table('vendor_products')->insert([
            'product_id' => $product->id,
            'vendor_id' => $vendorId,
            'vendor_product_id' => 'TB-'.$product->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('vendor_raw_records')->insert([
            'vendor_id' => $vendorId,
            'external_id' => 'TB-'.$product->id,
            'payload' => '{}',
            'payload_hash' => str_repeat('a', 64),
            'fetched_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($product->variants as $variant) {
            DB::table('vendor_offers')->insert([
                'product_variant_id' => $variant->id,
                'vendor_id' => $vendorId,
                'vendor_sku' => 'TB-SKU-'.$variant->id,
                'vendor_product_name' => $product->translateAttribute('name'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    $storefrontId = DB::table('storefront_brands')->insertGetId(['slug' => 'test-brand', 'name' => 'Test Brand', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('storefront_brand_members')->insert(['storefront_brand_id' => $storefrontId, 'brand_id' => $first->brand_id]);

    return [$first, $second];
}

it('shows what would be removed and changes nothing on a dry run', function (): void {
    [$first] = brandWithProducts();

    $this->artisan('catalogue:remove-brands', ['brands' => ['Test Brand'], '--dry-run' => true])
        ->expectsOutputToContain('Dry run: nothing was changed.')
        ->assertSuccessful();

    expect(Product::query()->whereKey($first->id)->exists())->toBeTrue()
        ->and(Brand::query()->where('name', 'Test Brand')->exists())->toBeTrue()
        ->and(DB::table('vendor_products')->where('product_id', $first->id)->exists())->toBeTrue();
});

it('plans the products, variants and what hangs off them', function (): void {
    brandWithProducts();

    $plan = app(BrandRemover::class)->plan(['Test Brand']);

    expect($plan['brands'])->toHaveCount(1)
        ->and($plan['brands'][0])->toMatchArray(['name' => 'Test Brand', 'products' => 2, 'published' => 2, 'variants' => 3])
        ->and($plan['counts']['vendor_products'])->toBe(2)
        ->and($plan['counts']['vendor_offers'])->toBe(3)
        ->and($plan['counts']['prices'])->toBe(3)
        ->and($plan['counts']['urls'])->toBe(2)
        ->and($plan['order_lines'])->toBe(0);
});

it('removes the brand with its products, variants, prices, URLs, import records and storefront record, and nothing else', function (): void {
    [$first, $second] = brandWithProducts();
    $variantIds = ProductVariant::query()->whereIn('product_id', [$first->id, $second->id])->pluck('id')->all();
    $other = Product::query()->where('brand_id', '!=', $first->brand_id)->where('status', 'published')->firstOrFail();
    $otherVariants = $other->variants()->count();
    $brandCount = Brand::query()->count();

    $this->artisan('catalogue:remove-brands', ['brands' => ['Test Brand'], '--force' => true])->assertSuccessful();

    expect(Product::withTrashed()->whereIn('id', [$first->id, $second->id])->count())->toBe(0)
        ->and(ProductVariant::withTrashed()->whereIn('id', $variantIds)->count())->toBe(0)
        ->and(DB::table('lunar_prices')->where('priceable_type', (new ProductVariant)->getMorphClass())->whereIn('priceable_id', $variantIds)->count())->toBe(0)
        ->and(DB::table('lunar_urls')->where('element_type', (new Product)->getMorphClass())->whereIn('element_id', [$first->id, $second->id])->count())->toBe(0)
        ->and(DB::table('lunar_collection_product')->whereIn('product_id', [$first->id, $second->id])->count())->toBe(0)
        ->and(DB::table('vendor_products')->whereIn('product_id', [$first->id, $second->id])->count())->toBe(0)
        ->and(DB::table('vendor_offers')->whereIn('product_variant_id', $variantIds)->count())->toBe(0)
        ->and(DB::table('vendor_raw_records')->where('external_id', 'like', 'TB-%')->count())->toBe(0)
        ->and(Brand::query()->where('name', 'Test Brand')->exists())->toBeFalse()
        ->and(DB::table('storefront_brands')->where('slug', 'test-brand')->exists())->toBeFalse()
        ->and(Brand::query()->count())->toBe($brandCount - 1)
        ->and(Product::query()->whereKey($other->id)->exists())->toBeTrue()
        ->and($other->variants()->count())->toBe($otherVariants);
});

it('matches a brand name in full and without regard to case', function (): void {
    brandWithProducts();

    expect(app(BrandRemover::class)->plan(['test brand'])['brands'])->toHaveCount(1)
        ->and(app(BrandRemover::class)->plan(['Test'])['brands'])->toBe([])
        ->and(app(BrandRemover::class)->plan(['Test'])['missing'])->toBe(['Test']);
});

it('fails, and removes nothing, when no brand has the name', function (): void {
    $products = Product::query()->count();

    $this->artisan('catalogue:remove-brands', ['brands' => ['No Such Brand'], '--force' => true])
        ->expectsOutputToContain('Nothing to remove.')
        ->assertFailed();

    expect(Product::query()->count())->toBe($products);
});

it('asks before deleting, and deletes nothing when the answer is no', function (): void {
    [$first] = brandWithProducts();

    $this->artisan('catalogue:remove-brands', ['brands' => ['Test Brand']])
        ->expectsConfirmation('Delete all of this for good? This cannot be undone.', 'no')
        ->assertFailed();

    expect(Product::query()->whereKey($first->id)->exists())->toBeTrue();
});

it('refuses to remove a brand while an order line points at one of its products', function (): void {
    [$first] = brandWithProducts();
    $variant = $first->variants()->firstOrFail();

    $order = Order::withoutEvents(fn (): Order => Order::factory()->create([
        'channel_id' => Channel::getDefault()->id,
        'status' => 'payment-received',
        'placed_at' => now(),
    ]));
    OrderLine::factory()->create(['order_id' => $order->id, 'purchasable_type' => (new ProductVariant)->getMorphClass(), 'purchasable_id' => $variant->id, 'type' => 'physical']);

    $this->artisan('catalogue:remove-brands', ['brands' => ['Test Brand'], '--force' => true])
        ->expectsOutputToContain('Orders are kept as history')
        ->assertFailed();

    expect(Product::query()->whereKey($first->id)->exists())->toBeTrue()
        ->and(Brand::query()->where('name', 'Test Brand')->exists())->toBeTrue();
});

it('keeps the removed fashion brands out of the Footsure import and out of the storefront brand seeder', function (): void {
    $removed = ['All Saints', 'Bearpaw', 'Boudavida', 'Castore', 'Columbia', 'Divaz', 'Dune', 'Florence By Mills', 'Herschel Bags', 'Karen Millen', 'Sperry', 'Ted Baker', 'Juicy Couture'];
    $excluded = config('vendorsync.footsure.excluded_brands');
    $seeder = (string) file_get_contents(database_path('seeders/StorefrontBrandSeeder.php'));

    foreach ($removed as $name) {
        expect($excluded)->toContain($name)
            ->and($seeder)->not->toContain("'{$name}'");
    }

    // HEYDUDE stays: it was left off the list on purpose.
    expect($excluded)->not->toContain('HEYDUDE')->toContain('Safety Jogger')
        ->and($seeder)->toContain("'HEYDUDE'");
});
