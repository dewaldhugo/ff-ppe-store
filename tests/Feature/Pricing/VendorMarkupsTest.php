<?php

declare(strict_types=1);

use App\Admin\Resources\VendorMarkupResource;
use App\Admin\Resources\VendorMarkupResource\Pages\ListVendorMarkups;
use App\Domain\VendorSync\Import\RepriceVendorJob;
use App\Domain\VendorSync\Import\VendorRepricer;
use App\Domain\VendorSync\Models\VendorMarkup;
use App\Domain\VendorSync\Normalisers\PricingRules;
use App\Domain\VendorSync\Normalisers\VendorMarkups;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Lunar\Admin\Models\Staff;
use Lunar\Models\Price;
use Tests\Support\CatalogueFactory;

// Vendor markups (admin, Sales): the markup of each vendor lives in the database, defaulting to 1.5, and an admin can reprice a
// vendor's current listing prices from the stored cost. Only listing prices change.

beforeEach(function (): void {
    config()->set('vendorsync.markup', '1.5');

    foreach (['SJ', 'FS', 'BS'] as $code) {
        config()->set("vendorsync.vendors.{$code}.markup", null);
    }

    Queue::fake();

    // Every Feature test starts with the fixture catalogue, whose Safety Jogger offers would be repriced too and change the counts.
    DB::table('vendor_offers')->delete();
});

/** A product with one variant per cost given, each offered by the vendor at that cost (pence). */
function vendorProduct(string $name, string $vendorCode, array $costs, int $price = 5000): array
{
    $product = CatalogueFactory::product($name, array_map(fn (int $i): array => ['colour' => 'Black', 'size' => (string) (6 + $i), 'stock' => 5], array_keys($costs)), price: $price);

    $vendorId = DB::table('vendors')->where('code', $vendorCode)->value('id')
        ?? DB::table('vendors')->insertGetId(['code' => $vendorCode, 'name' => $vendorCode, 'created_at' => now(), 'updated_at' => now()]);

    foreach ($product->variants->values() as $index => $variant) {
        DB::table('vendor_offers')->insert([
            'product_variant_id' => $variant->id,
            'vendor_id' => $vendorId,
            'vendor_sku' => $vendorCode.'-'.$name.'-'.$index,
            'vendor_product_name' => $name,
            'cost_price' => $costs[$index],
            'stock' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return [$product, $vendorId];
}

function listingPrices(object $product): array
{
    // The price column is cast to Lunar's Price object (even through value()), whose ->value is the pence.
    return $product->variants->map(fn ($variant): int => (int) Price::query()->where('priceable_id', $variant->id)->where('priceable_type', $variant->getMorphClass())->first()?->price->value)->all();
}

it('has each vendor as a row with no markup set, so the default of 1.5 applies', function (): void {
    expect(VendorMarkup::query()->orderBy('vendor_code')->pluck('name', 'vendor_code')->all())
        ->toBe(['BR' => 'Blackrock', 'BS' => 'Beeswift', 'FS' => 'Footsure', 'PW' => 'Portwest', 'SJ' => 'Safety Jogger', 'ST' => 'Stanley'])
        ->and(VendorMarkup::query()->whereNotNull('markup')->count())->toBe(0)
        ->and(PricingRules::markup('SJ'))->toBe('1.5');
});

it('uses the markup set in the database for a vendor, and the default for the others', function (): void {
    VendorMarkup::query()->where('vendor_code', 'SJ')->update(['markup' => '1.80']);

    // The saved event is not fired by a query update, as in a seeder: the markups are read once per container, so drop them.
    app(VendorMarkups::class)->flush();

    expect(PricingRules::markup('SJ'))->toBe('1.80')
        ->and(PricingRules::markup('FS'))->toBe('1.5');
});

it('picks up a markup saved through the model straight away', function (): void {
    expect(PricingRules::markup('FS'))->toBe('1.5');

    VendorMarkup::query()->where('vendor_code', 'FS')->firstOrFail()->update(['markup' => '2.25']);

    expect(PricingRules::markup('FS'))->toBe('2.25');
});

it('changes the pricing fingerprint with the markup, so the importer reprices the vendor on its next run', function (): void {
    $before = PricingRules::fingerprint('SJ');

    VendorMarkup::query()->where('vendor_code', 'SJ')->firstOrFail()->update(['markup' => '1.70']);

    expect(PricingRules::fingerprint('SJ'))->not->toBe($before);
});

it('reprices a vendor\'s listing prices from the stored cost at its markup, to the penny', function (): void {
    [$product] = vendorProduct('Reprice Boot', 'SJ', [3000, 3333]);
    [$other] = vendorProduct('Other Vendor Boot', 'FS', [3000]);

    VendorMarkup::query()->where('vendor_code', 'SJ')->firstOrFail()->update(['markup' => '2.00']);

    $result = app(VendorRepricer::class)->run('SJ');

    expect(listingPrices($product))->toBe([6000, 6666])
        ->and(listingPrices($other))->toBe([5000])
        ->and($result)->toMatchArray(['vendor' => 'SJ', 'markup' => '2.00', 'variants' => 2, 'changed' => 2, 'products' => 1]);

    $row = VendorMarkup::query()->where('vendor_code', 'SJ')->firstOrFail();

    expect((float) $row->applied_markup)->toBe(2.0)->and($row->applied_at)->not->toBeNull();
});

it('writes nothing on a dry run, and counts what would change', function (): void {
    [$product] = vendorProduct('Dry Run Boot', 'SJ', [3000]);

    VendorMarkup::query()->where('vendor_code', 'SJ')->firstOrFail()->update(['markup' => '2.00']);

    $result = app(VendorRepricer::class)->run('SJ', dryRun: true);

    expect(listingPrices($product))->toBe([5000])
        ->and($result['changed'])->toBe(1)
        ->and(VendorMarkup::query()->where('vendor_code', 'SJ')->value('applied_markup'))->toBeNull();
});

it('leaves a variant alone that has no cost, and one that two vendors supply', function (): void {
    [$noCost] = vendorProduct('No Cost Boot', 'SJ', [0]);
    [$shared, $sjId] = vendorProduct('Shared Boot', 'SJ', [3000]);

    $fsId = DB::table('vendors')->where('code', 'FS')->value('id')
        ?? DB::table('vendors')->insertGetId(['code' => 'FS', 'name' => 'Footsure', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('vendor_offers')->insert([
        'product_variant_id' => $shared->variants->first()->id, 'vendor_id' => $fsId, 'vendor_sku' => 'FS-SHARED',
        'vendor_product_name' => 'Shared Boot', 'cost_price' => 3100, 'stock' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    VendorMarkup::query()->where('vendor_code', 'SJ')->firstOrFail()->update(['markup' => '2.00']);

    expect(app(VendorRepricer::class)->run('SJ')['changed'])->toBe(0)
        ->and(listingPrices($noCost))->toBe([5000])
        ->and(listingPrices($shared))->toBe([5000]);
});

it('clears a compare price that the new price reaches, and keeps one that is still above it', function (): void {
    [$product] = vendorProduct('Compare Boot', 'SJ', [3000, 3000]);
    [$low, $high] = $product->variants->values();

    Price::query()->where('priceable_id', $low->id)->where('priceable_type', $low->getMorphClass())->update(['compare_price' => 5000]);
    Price::query()->where('priceable_id', $high->id)->where('priceable_type', $high->getMorphClass())->update(['compare_price' => 9000]);

    VendorMarkup::query()->where('vendor_code', 'SJ')->firstOrFail()->update(['markup' => '2.00']);

    app(VendorRepricer::class)->run('SJ');

    $compare = fn ($variant) => DB::table((new Price)->getTable())->where('priceable_id', $variant->id)->where('priceable_type', $variant->getMorphClass())->value('compare_price');

    expect($compare($low))->toBeNull()->and($compare($high))->toBe(9000);
});

it('is run by the command, with a dry run', function (): void {
    [$product] = vendorProduct('Command Boot', 'SJ', [3000]);

    VendorMarkup::query()->where('vendor_code', 'SJ')->firstOrFail()->update(['markup' => '2.00']);

    $this->artisan('vendorsync:reprice', ['vendor' => 'SJ', '--dry-run' => true])->assertSuccessful();
    expect(listingPrices($product))->toBe([5000]);

    $this->artisan('vendorsync:reprice', ['vendor' => 'SJ'])->assertSuccessful();
    expect(listingPrices($product))->toBe([6000]);
});

// --- The admin page ----------------------------------------------------------------------------------

function markupAdmin(bool $admin = true): Staff
{
    $staff = Staff::factory()->create(['admin' => $admin]);

    test()->actingAs($staff, 'staff');
    Filament::setCurrentPanel(Filament::getPanel('lunar'));

    return $staff;
}

it('is closed to staff who are not admins', function (): void {
    markupAdmin(admin: false);

    expect(VendorMarkupResource::canViewAny())->toBeFalse();
    $this->get(VendorMarkupResource::getUrl('index'))->assertForbidden();
});

it('is open to admins', function (): void {
    markupAdmin(admin: true);

    expect(VendorMarkupResource::canViewAny())->toBeTrue();
    $this->get(VendorMarkupResource::getUrl('index'))->assertSuccessful()->assertSee('Safety Jogger')->assertSee('Footsure')->assertSee('Beeswift');
});

it('sits under Sales in the admin menu', function (): void {
    expect(VendorMarkupResource::getNavigationGroup())->toBe(__('lunarpanel::global.sections.sales'));
});

it('sets a vendor\'s markup and queues the repricing', function (): void {
    markupAdmin();

    $row = VendorMarkup::query()->where('vendor_code', 'SJ')->firstOrFail();

    Livewire::test(ListVendorMarkups::class)
        ->callTableAction('setMarkup', $row, data: ['markup' => '1.85', 'reprice' => true])
        ->assertHasNoTableActionErrors();

    expect($row->fresh()->markup)->toBe('1.85');

    Queue::assertPushed(RepriceVendorJob::class, fn (RepriceVendorJob $job): bool => $job->vendorCode === 'SJ' && $job->queue === 'default');
});

it('saves a markup without repricing when asked not to', function (): void {
    markupAdmin();

    $row = VendorMarkup::query()->where('vendor_code', 'FS')->firstOrFail();

    Livewire::test(ListVendorMarkups::class)
        ->callTableAction('setMarkup', $row, data: ['markup' => '1.60', 'reprice' => false])
        ->assertHasNoTableActionErrors();

    expect($row->fresh()->markup)->toBe('1.60');

    Queue::assertNotPushed(RepriceVendorJob::class);
});

it('refuses a markup outside 1 to 5', function (): void {
    markupAdmin();

    $row = VendorMarkup::query()->where('vendor_code', 'BS')->firstOrFail();

    foreach (['0.50', '5.50'] as $bad) {
        Livewire::test(ListVendorMarkups::class)
            ->callTableAction('setMarkup', $row, data: ['markup' => $bad, 'reprice' => false])
            ->assertHasTableActionErrors(['markup']);
    }

    expect($row->fresh()->markup)->toBeNull();
});

it('reprices on request from the list', function (): void {
    markupAdmin();

    $row = VendorMarkup::query()->where('vendor_code', 'BS')->firstOrFail();

    Livewire::test(ListVendorMarkups::class)->callTableAction('reprice', $row);

    Queue::assertPushed(RepriceVendorJob::class, fn (RepriceVendorJob $job): bool => $job->vendorCode === 'BS');
});

it('does not touch orders: a placed order line keeps the cost and price it was placed at', function (): void {
    // The repricer only writes lunar_prices; order lines are never read or written by it.
    expect((new ReflectionClass(VendorRepricer::class))->getFileName())->not->toBeFalse();

    $source = file_get_contents((new ReflectionClass(VendorRepricer::class))->getFileName());

    expect($source)->not->toContain('order_lines')->not->toContain('lunar_orders');
});
