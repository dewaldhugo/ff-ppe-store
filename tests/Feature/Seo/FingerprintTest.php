<?php

declare(strict_types=1);

use App\Domain\Seo\ContentFingerprint;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Product;

afterEach(function (): void {
    Carbon::setTestNow();
});

/** The stored fingerprint of a product: [hash, content_modified_at]. */
function fingerprintOf(Product $product): array
{
    $row = DB::table('seo_fingerprints')
        ->where('fingerprintable_type', $product->getMorphClass())
        ->where('fingerprintable_id', $product->id)
        ->first();

    return [$row?->content_hash, $row?->content_modified_at];
}

function fingerprintProduct(): Product
{
    // A published product with variants and prices.
    return Product::query()->where('status', 'published')->whereHas('variants.prices')->with('variants.prices')->firstOrFail();
}

/** Changes a product's description. The command reads the table, so it does not matter that this goes through the model. */
function setDescription(Product $product, string $description): void
{
    $current = Product::query()->findOrFail($product->id);
    $current->update(['attribute_data' => $current->attribute_data->merge(['description' => new TranslatedText(['en' => new Text($description)])])]);
}

it('backfills every product with a hash and a content_modified_at taken from created_at, not today', function (): void {
    $product = fingerprintProduct();
    DB::table($product->getTable())->where('id', $product->id)->update(['created_at' => '2025-02-03 04:05:06']);

    $this->artisan('seo:fingerprint')->assertSuccessful();

    [$hash, $modified] = fingerprintOf($product);

    expect($hash)->toMatch('/^[a-f0-9]{64}$/')
        ->and($modified)->toBe('2025-02-03 04:05:06')
        ->and(DB::table('seo_fingerprints')->count())->toBe(Product::query()->count())
        ->and(DB::table('seo_fingerprints')->whereNull('content_hash')->orWhereNull('content_modified_at')->count())->toBe(0);
});

it('does not move content_modified_at when the content is unchanged, whatever the import touches', function (): void {
    $product = fingerprintProduct();
    DB::table($product->getTable())->where('id', $product->id)->update(['created_at' => '2025-02-03 04:05:06']);
    DB::table('lunar_product_variants')->where('product_id', $product->id)->update(['stock' => 10, 'purchasable' => 'in_stock']);

    $this->artisan('seo:fingerprint')->assertSuccessful();
    $before = fingerprintOf($product);

    Carbon::setTestNow('2026-12-20 10:00:00');

    // What the import does on every run: touch updated_at on every row and rewrite the same stock.
    DB::table($product->getTable())->update(['updated_at' => now()]);
    DB::table('lunar_product_variants')->where('product_id', $product->id)->increment('stock', 3);

    $this->artisan('seo:fingerprint')->assertSuccessful()
        ->expectsOutputToContain('0 changed');

    expect(fingerprintOf($product))->toBe($before);
});

it('does not move it for whitespace, markup or line break changes in the description', function (): void {
    $product = fingerprintProduct();
    setDescription($product, 'A light safety boot with a steel toe cap.');

    $this->artisan('seo:fingerprint')->assertSuccessful();
    $before = fingerprintOf($product);

    Carbon::setTestNow('2026-12-20 10:00:00');
    setDescription($product, "  <p>A light  safety boot\n with a steel   toe cap.</p>\n");

    $this->artisan('seo:fingerprint')->assertSuccessful();

    expect(fingerprintOf($product))->toBe($before);
});

it('moves it to now when the description changes', function (): void {
    $product = fingerprintProduct();
    setDescription($product, 'A light safety boot with a steel toe cap.');

    $this->artisan('seo:fingerprint')->assertSuccessful();
    [$hash] = fingerprintOf($product);

    Carbon::setTestNow('2026-12-20 10:00:00');
    setDescription($product, 'A light safety boot with a composite toe cap.');

    $this->artisan('seo:fingerprint')->assertSuccessful()->expectsOutputToContain('1 changed');

    [$newHash, $modified] = fingerprintOf($product);

    expect($newHash)->not->toBe($hash)
        ->and($modified)->toBe('2026-12-20 10:00:00');
});

it('moves it to now when a price changes, even when written straight to the table', function (): void {
    $product = fingerprintProduct();

    $this->artisan('seo:fingerprint')->assertSuccessful();
    [$hash, $before] = fingerprintOf($product);

    Carbon::setTestNow('2026-12-21 11:30:00');

    $price = $product->variants->first()->prices->first();
    DB::table('lunar_prices')->where('id', $price->id)->update(['price' => (int) $price->getRawOriginal('price') + 100]);

    $this->artisan('seo:fingerprint')->assertSuccessful();

    [$newHash, $modified] = fingerprintOf($product);

    expect($newHash)->not->toBe($hash)
        ->and($modified)->toBe('2026-12-21 11:30:00')
        ->and($modified)->not->toBe($before);

    // The next run, with nothing new, leaves the new date alone.
    Carbon::setTestNow('2026-12-22 08:00:00');
    $this->artisan('seo:fingerprint')->assertSuccessful();

    expect(fingerprintOf($product)[1])->toBe('2026-12-21 11:30:00');
});

it('moves it when a variant goes out of stock, but not when its count changes', function (): void {
    $product = fingerprintProduct();
    $variants = DB::table('lunar_product_variants')->where('product_id', $product->id);
    $variants->update(['stock' => 10, 'purchasable' => 'in_stock']);

    $this->artisan('seo:fingerprint')->assertSuccessful();
    $before = fingerprintOf($product);

    Carbon::setTestNow('2026-12-22 08:00:00');
    DB::table('lunar_product_variants')->where('product_id', $product->id)->update(['stock' => 4]);
    $this->artisan('seo:fingerprint')->assertSuccessful();

    expect(fingerprintOf($product))->toBe($before);

    DB::table('lunar_product_variants')->where('product_id', $product->id)->update(['stock' => 0]);
    $this->artisan('seo:fingerprint')->assertSuccessful();

    expect(fingerprintOf($product)[1])->toBe('2026-12-22 08:00:00');
});

it('removes the fingerprint of a product that no longer exists', function (): void {
    $this->artisan('seo:fingerprint')->assertSuccessful();

    $product = fingerprintProduct();
    DB::table($product->getTable())->where('id', $product->id)->update(['deleted_at' => now()]);

    $this->artisan('seo:fingerprint')->assertSuccessful()->expectsOutputToContain('1 removed');

    expect(fingerprintOf($product))->toBe([null, null]);
});

it('hashes the same product the same way twice, and normalises text before hashing', function (): void {
    $product = Product::query()->with(ContentFingerprint::RELATIONS)->where('status', 'published')->firstOrFail();
    $fingerprint = app(ContentFingerprint::class);

    expect($fingerprint->forProduct($product))->toBe($fingerprint->forProduct($product))
        ->and(ContentFingerprint::text("  a \n\t b  "))->toBe('a b');
});

it('is scheduled after the imports, and runs the sitemap after it', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event): bool => str_contains((string) $event->command, 'seo:fingerprint'));

    expect($events)->toHaveCount(2)
        ->and($events->pluck('expression')->all())->toBe(['30 4 * * *', '45 9 * * *']);
});
