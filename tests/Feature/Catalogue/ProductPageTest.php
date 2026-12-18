<?php

declare(strict_types=1);

use App\Domain\Catalogue\Media\PlaceholderImageGenerator;
use App\Domain\Catalogue\Media\ProductMediaDefinitions;
use App\Domain\Catalogue\Related\RelatedProductIds;
use App\Livewire\Catalogue\ProductPage;
use App\Models\User;
use Database\Seeders\FixtureCatalogueSeeder;
use Database\Seeders\StorefrontBrandSeeder;
use Livewire\Livewire;
use Lunar\FieldTypes\ListField;
use Lunar\FieldTypes\Text;
use Lunar\Models\Brand;
use Lunar\Models\Product;
use Lunar\Models\Url;
use Meilisearch\Client;
use Tests\Support\CatalogueFactory;
use Tests\Support\SearchIndex;

// Only signed-in customers see prices (tests/Feature/Storefront/PriceGatingTest.php covers guests).
beforeEach(function (): void {
    $this->actingAs(User::factory()->create(), 'web');
});

/**
 * @return array<string, mixed>
 */
function structuredData(string $html): array
{
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

    expect($matches)->not->toBeEmpty();

    return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
}

/**
 * The `data-colour` of every gallery image on the page.
 *
 * @return list<string>
 */
function galleryColours(string $html): array
{
    preg_match_all('/data-colour="([^"]*)"/', $html, $matches);

    return array_values(array_unique($matches[1]));
}

/**
 * Sizes in the quantity-per-size table whose input is not disabled.
 *
 * @return list<string>
 */
function enabledSizes(string $html): array
{
    preg_match('#<table[^>]*data-size-table.*?</table>#s', $html, $table);
    preg_match_all('#<input(?![^>]*\sdisabled)[^>]*data-size-quantity="([^"]+)"#s', $table[0] ?? '', $matches);

    return $matches[1];
}

it('shows a breadcrumb: Products, the category path, then the product as the current page, with no Home', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<nav aria-label="Breadcrumb".*?</nav>#s', $html, $nav);
    // Livewire adds <!--[if BLOCK]--> markers around @if blocks, so skip comments between the tags.
    preg_match_all('#<li([^>]*)>\s*(?:<!--.*?-->\s*)*(?:<a href="([^"]+)"[^>]*>([^<]+)</a>|<span[^>]*>([^<]+)</span>)#s', $nav[0], $items, PREG_SET_ORDER);

    $trail = array_map(fn (array $item): array => [$item[3] !== '' ? $item[3] : $item[4], $item[2] ?: null], $items);

    expect($trail)->toBe([
        ['Products', route('shop')],
        ['Safety Footwear', route('category', 'safety-footwear')],
        ['Safety Shoes', route('category', 'safety-footwear/safety-shoes')],
        ['LIGERO', null],
    ])
        // The current page is text, marked aria-current, and it is the last item.
        ->and(substr_count($nav[0], 'aria-current="page"'))->toBe(1)
        ->and($items[3][1])->toContain('aria-current="page"')
        // The breadcrumb sits above the product heading.
        ->and(strpos($html, 'aria-label="Breadcrumb"'))->toBeLessThan(strpos($html, 'id="product-heading"'));
});

it('shows the product with its price, description and specification', function (): void {
    $this->get(route('product', 'safety-jogger-ligero'))
        ->assertOk()
        ->assertSee('LIGERO')
        ->assertSee('Lightweight ESD Safety Shoes')
        ->assertSee('Ultra-light, flexible safety shoe')
        ->assertSee('£68.90')
        ->assertSee('ex VAT')
        ->assertSee('Slip resistant (SRC)')
        ->assertSee('ESD, electrostatic dissipative')
        ->assertSee('Metal free')
        ->assertSee('Nano Carbon')
        ->assertSee('EN ISO 20345:2011')
        ->assertSee('https://www.youtube.com/embed/fux4KhcHMLw')
        ->assertSee('UK Size')
        ->assertSee('EU Size')
        ->assertSeeHtml('data-size-row="8"');
});

it('returns 404 for an unknown or draft product', function (): void {
    $this->get(route('product', 'does-not-exist'))->assertNotFound();

    CatalogueFactory::product('Hidden', [['stock' => 1]], status: 'draft');

    $this->get(route('product', 'test-brand-hidden'))->assertNotFound();
});

it('pre-selects the first in-stock colour and puts it in the query string', function (): void {
    Livewire::test(ProductPage::class, ['slug' => 'safety-jogger-ligero'])
        ->assertSet('colour', 'navy')
        ->assertSet('choices', [])
        ->assertSee('Colour')
        ->assertDontSee('Please select');
});

it('restores the colour from the query string', function (): void {
    Livewire::withQueryParams(['colour' => 'black'])
        ->test(ProductPage::class, ['slug' => 'safety-jogger-ligero'])
        ->assertSet('colour', 'black');
});

it('shows only black images and the sizes available in black when Black is selected', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero').'?colour=black')->assertOk()->getContent();

    expect(galleryColours($html))->toBe(['Black'])
        ->and(enabledSizes($html))->toBe(['3.5', '4', '5', '6', '6.5', '7', '8', '9', '10.5', '11', '12'])
        ->and($html)->toContain('data-size-row="10"');

    $navy = $this->get(route('product', 'safety-jogger-ligero').'?colour=navy')->getContent();

    expect(galleryColours($navy))->toBe(['Navy'])
        ->and(enabledSizes($navy))->toContain('10');
});

it('switches the gallery when a colour is chosen', function (): void {
    $component = Livewire::test(ProductPage::class, ['slug' => 'safety-jogger-ligero'])
        ->call('choose', 'colour', 'orange')
        ->assertSet('colour', 'orange');

    expect(galleryColours($component->html()))->toBe(['Orange']);
});

it('adds every size with a quantity typed as its own cart line, in one submit', function (): void {
    Livewire::test(ProductPage::class, ['slug' => 'safety-jogger-ligero'])
        // A size is never "missing": nothing needs choosing before the table itself can be used.
        ->assertSet('missingOption', null)
        ->set('sizeQuantities.8', '2')
        ->set('sizeQuantities.9', '1')
        ->call('addToCart')
        ->assertSet('added', true)
        ->assertSet('addedQuantity', 3)
        // The fields keep showing what is now in the cart, rather than clearing.
        ->assertSet('sizeQuantities', ['8' => '2', '9' => '1']);
});

it('pre-fills the quantity-per-size fields from the cart, for that colour and size, on a fresh page load', function (): void {
    Livewire::withQueryParams(['colour' => 'navy'])
        ->test(ProductPage::class, ['slug' => 'safety-jogger-ligero'])
        ->set('sizeQuantities.9', '4')
        ->call('addToCart')
        ->assertSet('addedQuantity', 4);

    // A brand new component instance, same colour: the row already shows the cart's own quantity.
    Livewire::withQueryParams(['colour' => 'navy'])
        ->test(ProductPage::class, ['slug' => 'safety-jogger-ligero'])
        ->assertSet('sizeQuantities.9', '4')
        // Orange has nothing in the cart, so its own size 9 is untouched.
        ->call('choose', 'colour', 'orange')
        ->assertSet('sizeQuantities.9', null);

    // Typing a bigger number than the field was prefilled with grows the cart line to match it.
    Livewire::withQueryParams(['colour' => 'navy'])
        ->test(ProductPage::class, ['slug' => 'safety-jogger-ligero'])
        ->assertSet('sizeQuantities.9', '4')
        ->set('sizeQuantities.9', '6')
        ->call('addToCart')
        ->assertSet('sizeQuantities.9', '6')
        ->assertSee('6 items in your cart.');
});

it('names the colour when the colour is what is missing', function (): void {
    CatalogueFactory::product('Sold Out', [
        ['colour' => 'Test Red', 'size' => '6', 'stock' => 0],
        ['colour' => 'Test Green', 'size' => '6', 'stock' => 0],
    ]);

    Livewire::test(ProductPage::class, ['slug' => 'test-brand-sold-out'])
        ->assertSet('colour', '')
        ->call('addToCart')
        ->assertSee('Please select a colour');
});

it('shows a single-value option as text instead of a picker, with the size table below it', function (): void {
    $html = $this->get(route('product', 'amblers-safety-fs9'))->assertOk()->getContent();

    expect($html)->toMatch('#<p data-option="colour" data-fixed>.*?Black#s')
        ->and($html)->not->toContain('<fieldset data-option="colour"')
        ->and($html)->toContain('data-size-table');
});

it('adds a product with one variant and no options directly', function (): void {
    CatalogueFactory::product('Plain', [['stock' => 4]]);

    Livewire::test(ProductPage::class, ['slug' => 'test-brand-plain'])
        ->set('quantity', '1')
        ->call('addToCart')
        ->assertSet('missingOption', null)
        ->assertSet('added', true);
});

it('disables sizes without stock but still shows them', function (): void {
    $html = $this->get(route('product', 'amblers-safety-fs9'))->getContent();

    // FS9: 5, 6 and 7 are in stock; 4, 10, 11 and 12 are not.
    expect(enabledSizes($html))->toBe(['5', '6', '7']);

    foreach (['4', '10', '11', '12'] as $size) {
        expect($html)->toContain('data-size-row="'.$size.'"');
    }
});

it('leaves a colour available as long as any of its sizes has stock, since a size is never chosen first', function (): void {
    // Black's size 10 is out of stock, but its other sizes are not, so Black itself stays enabled.
    $html = $this->get(route('product', 'safety-jogger-ligero'))->getContent();

    expect($html)->not->toMatch('#<button[^>]*data-value="black"[^>]*\sdisabled#s');
});

it('shows an aggregate stock message that does not depend on any one size', function (string $slug, string $message): void {
    Livewire::test(ProductPage::class, ['slug' => $slug])->assertSee($message);
})->with([
    ['safety-jogger-ligero', 'In stock'],
    ['maxguard-sx310', 'Out of stock'],
]);

it('shows a standard rated product ex VAT, without its RRP', function (): void {
    $this->get(route('product', 'safety-jogger-ligero'))
        ->assertSee('£68.90')
        ->assertDontSee('£76.50')
        ->assertSee('ex VAT')
        ->assertDontSee('£82.68')
        ->assertDontSee('£91.80')
        ->assertDontSee('inc VAT');
});

it('shows a zero-protective product ex VAT, with no VAT note under the price', function (): void {
    $this->get(route('product', 'amblers-safety-fs9'))
        ->assertSee('£52.48')
        ->assertSee('ex VAT')
        ->assertDontSee('Zero rated for VAT')
        ->assertDontSee('VAT at 20% applies when buying for employees');
});

it('shows no employer VAT note on a standard rated product', function (): void {
    $this->get(route('product', 'safety-jogger-ligero'))->assertDontSee('buying for employees');
});

it('outputs Product structured data with an offer per variant', function (): void {
    $data = structuredData($this->get(route('product', 'safety-jogger-ligero'))->getContent());
    $offers = collect($data['offers'])->keyBy('sku');

    expect($data['@context'])->toBe('https://schema.org')
        ->and($data['@type'])->toBe('Product')
        ->and($data['name'])->toBe('Safety Jogger LIGERO')
        ->and($data['brand'])->toBe(['@type' => 'Brand', 'name' => 'Safety Jogger'])
        ->and($data['url'])->toBe(route('product', 'safety-jogger-ligero'))
        ->and($data['image'])->toHaveCount(3)
        ->and($offers)->toHaveCount(36)
        ->and($offers['SJ-1492552'])->toMatchArray([
            '@type' => 'Offer',
            'priceSpecification' => [
                '@type' => 'UnitPriceSpecification',
                'price' => '68.90',
                'priceCurrency' => 'GBP',
                'valueAddedTaxIncluded' => false,
            ],
            'availability' => 'https://schema.org/InStock',
            'gtin13' => '5400812979016',
            'url' => route('product', 'safety-jogger-ligero').'?colour=navy',
        ])
        ->and($offers['SJ-1492635']['availability'])->toBe('https://schema.org/OutOfStock');
});

it('states every offer price ex VAT, explicitly, in the structured data', function (): void {
    $ligero = structuredData($this->get(route('product', 'safety-jogger-ligero'))->getContent());
    $fs9 = structuredData($this->get(route('product', 'amblers-safety-fs9'))->getContent());

    foreach ([$ligero, $fs9] as $data) {
        foreach ($data['offers'] as $offer) {
            // Only the specification carries a price, and it says VAT is not in it.
            expect($offer)->not->toHaveKey('price')
                ->and($offer['priceSpecification']['@type'])->toBe('UnitPriceSpecification')
                ->and($offer['priceSpecification']['valueAddedTaxIncluded'])->toBeFalse()
                ->and($offer['priceSpecification']['priceCurrency'])->toBe('GBP');
        }
    }

    // LIGERO is 68.90 ex VAT (82.68 inc VAT); the zero-protective FS9 is 52.48 either way.
    expect($ligero['offers'][0]['priceSpecification']['price'])->toBe('68.90')
        ->and($fs9['offers'][0]['priceSpecification']['price'])->toBe('52.48');
});

it('has a canonical URL without the colour', function (): void {
    $this->get(route('product', 'safety-jogger-ligero').'?colour=black')
        ->assertSee('<link rel="canonical" href="'.route('product', 'safety-jogger-ligero').'">', false);
});

it('lists published cross-sell products only', function (): void {
    app(FixtureCatalogueSeeder::class)->run(base_path('tests/Fixtures/related-products.json'));

    $html = $this->get(route('product', 'safety-jogger-duplicate'))->assertOk()->getContent();

    expect($html)->toContain('Related products')
        ->and($html)->toContain(route('product', 'safety-jogger-duplicate-2'));

    Url::query()->where('slug', 'safety-jogger-duplicate-2')->sole()->element->update(['status' => 'draft']);

    $this->get(route('product', 'safety-jogger-duplicate'))->assertOk()->assertDontSee(route('product', 'safety-jogger-duplicate-2'));
});

/** The URL of the published product with this name. */
function relatedTestUrl(string $name): string
{
    $product = Product::query()->where('status', 'published')->get()
        ->first(fn (Product $product): bool => $product->translateAttribute('name') === $name);

    expect($product)->not->toBeNull();

    return route('product', $product->defaultUrl->slug);
}

/** The related products section of a page, or an empty string. */
function relatedSection(string $html): string
{
    preg_match('#<section[^>]*data-testid="related".*?</section>#s', $html, $section);

    return $section[0] ?? '';
}

it('fills the related products with in-stock products from the same category when there are no vendor links', function (): void {
    SearchIndex::use();

    $section = relatedSection($this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent());

    // Safety Shoes holds Ligero, SX310 (nothing in stock) and FS65.
    expect($section)->toContain('Related products')
        ->and($section)->toContain(relatedTestUrl('FS65'))
        ->and($section)->not->toContain(relatedTestUrl('SX310'))
        ->and($section)->not->toContain(route('product', 'safety-jogger-ligero'))
        ->and($section)->not->toContain(relatedTestUrl('Classic'));
});

it('offers up to six related products, in two rows of three, six across on a very wide screen', function (): void {
    expect(RelatedProductIds::MINIMUM)->toBe(6)
        ->and(RelatedProductIds::MAXIMUM)->toBe(6);

    SearchIndex::use();

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-testid="related".*?<ul class="([^"]*)"#s', $html, $grid);

    expect($grid[1] ?? '')->toContain('grid-cols-2')->toContain('md:grid-cols-3')->toContain('2xl:grid-cols-6')
        ->and(substr_count(relatedSection($html), 'data-related-product='))->toBeLessThanOrEqual(6);
});

it('shows the related products on the same card as the listings', function (): void {
    SearchIndex::use();

    $related = relatedSection($this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent());
    $listing = $this->get(route('category', 'safety-footwear/safety-shoes'))->assertOk()->getContent();

    // FS65 comes in several colours, so its card has swatches, a price and the View product button, like in the listing.
    expect($related)->toContain('data-swatches')
        ->and($related)->toContain('data-price')
        ->and($related)->toContain('data-view-product')
        ->and($related)->toContain('group relative flex flex-col rounded border border-border p-3')
        ->and($listing)->toContain('group relative flex flex-col rounded border border-border p-3')
        ->and($listing)->toContain('data-view-product');
});

it('shows the brand logo above the product name, linking to the brand page', function (): void {
    $this->seed(StorefrontBrandSeeder::class);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<a[^>]*data-product-brand="safety-jogger"[^>]*>.*?</a>#s', $html, $brand);

    expect($brand[0] ?? '')->toContain('href="'.route('brands.show', 'safety-jogger').'"')
        ->toContain('data-product-brand-logo')
        ->toContain(asset('images/brands/trimmed/safety-jogger.png'))
        ->toContain('w-[100px]')
        ->toContain('alt="Safety Jogger"')
        ->and(strpos($html, 'data-product-brand-logo'))->toBeLessThan(strpos($html, 'id="product-heading"'));
});

it('shows the brand name instead when it has no logo', function (): void {
    // Test Brand has no storefront brand record, so no logo.
    CatalogueFactory::product('Plain', [['stock' => 1]]);

    $html = $this->get(route('product', 'test-brand-plain'))->assertOk()->getContent();

    preg_match('#<a[^>]*data-product-brand=[^>]*>.*?</a>#s', $html, $brand);

    expect($brand[0] ?? '')->toContain('data-product-brand="test-brand"')->toContain('Test Brand')->not->toContain('<img');
});

it('shows the safety class beside the product name, 20% smaller, on the light teal of the menu', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<h1 id="product-heading".*?</h1>#s', $html, $heading);
    $heading = $heading[0] ?? '';

    expect($heading)->toContain('LIGERO')
        ->and($heading)->toMatch('#<span class="[^"]*bg-brand-teal-light[^"]*text-\[1\.41075rem\][^"]*text-brand-navy[^"]*" data-name-class>S1P</span>#')
        // After the name, in the same heading.
        ->and(strpos($heading, 'LIGERO'))->toBeLessThan(strpos($heading, 'data-name-class'));
});

it('shows no class beside the name of a product that has none', function (): void {
    CatalogueFactory::product('Plain', [['stock' => 1]]);

    $html = $this->get(route('product', 'test-brand-plain'))->assertOk()->getContent();

    expect($html)->not->toContain('data-name-class');
});

it('shows the price 44% larger than it started, in weight 600, in navy', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<p[^>]*data-price>.*?</p>#s', $html, $price);

    // The price is 2.03148rem (it has been resized with the site's type scale), semi-bold, in navy.
    expect($price[0] ?? '')->toContain('£68.90')
        ->and($price[0])->toMatch('#<span class="text-\[2\.03148rem\] font-semibold text-brand-navy">£68\.90</span>#');
});

it('gives the product name some room above and below', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    expect($html)->toMatch('#<h1 id="product-heading" class="[^"]*leading-tight[^"]*">#')
        ->and($html)->toMatch('#<p class="mt-2 text-lg text-ink-muted">#');
});

it('shows the safety standard as the vendor does: the codes on one line, the standards under it', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-safety-standard.*?</section>#s', $html, $panel);
    $panel = $panel[0] ?? '';

    expect($panel)->toContain('Safety standard')
        // The class is beside the name, not repeated here.
        ->and($panel)->not->toContain('data-safety-class')->not->toContain('>S1P<')
        ->and($panel)->toMatch('#data-safety-code[^>]*>SRC<#')
        ->and($panel)->toMatch('#data-safety-code[^>]*>CI<#')
        ->and($panel)->toMatch('#data-safety-code[^>]*>ESD<#')
        // METAL_FREE is a phrase, not a code, so it is not in the short line.
        ->and($panel)->not->toContain('>METAL_FREE<')
        ->and($panel)->toMatch('#data-standards[^>]*>ASTM F2413:2024 - EN ISO 20345:2011<#')
        // What a code means is its hover text, not more lines in the block.
        ->and($panel)->toContain('title="Cold insulated (CI): The sole insulates the foot against cold ground."')
        ->and($panel)->not->toContain('<dl')
        ->and($panel)->not->toContain('border');

    // The codes come before the standards.
    expect(strpos($panel, 'data-safety-code'))->toBeLessThan(strpos($panel, 'data-standards'));

    // They are no longer rows of the specification table as well.
    preg_match('#<table[^>]*data-testid="specification".*?</table>#s', $html, $table);

    expect($table[0] ?? '')->not->toContain('Safety class')->not->toContain('>Standards<')->not->toContain('>Features<');
});

it('shows fastening in the specification, and no country of origin', function (): void {
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $data = $product->attribute_data;
    $data['fastening'] = new Text('Laces');
    $product->update(['attribute_data' => $data]);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<table[^>]*data-testid="specification".*?</table>#s', $html, $table);

    expect($table[0] ?? '')->toContain('Fastening')->toContain('Laces')->not->toContain('Country of origin')->not->toContain('China');
});

it('lists the industries as links to the listing filtered to each', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-industries.*?</section>#s', $html, $section);
    $section = $section[0] ?? '';

    expect($section)->toContain('Industries')
        ->and($section)->toContain('href="'.route('search', ['industry' => ['Automotive']]).'"')
        ->and($section)->toContain('data-industry="Logistics"')
        ->and($section)->toContain('data-industry="Industry"');
});

it('leaves out the safety standard and industries when the product has none', function (): void {
    CatalogueFactory::product('Plain', [['stock' => 1]]);

    $html = $this->get(route('product', 'test-brand-plain'))->assertOk()->getContent();

    expect($html)->not->toContain('data-safety-standard')
        ->and($html)->not->toContain('data-industries');
});

it('shows the vendor pictograms that have an icon file, with their names', function (): void {
    $directory = public_path('images/pictograms');
    $icon = $directory.'/zz-test-icon.png';

    if (! is_dir($directory)) {
        mkdir($directory, 0755, true);
    }

    file_put_contents($icon, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

    try {
        $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
        $data = $product->attribute_data;
        $data['pictograms'] = new ListField(['zz-test-icon|Test icon', 'no-such-file|Missing icon', 'bad name|Bad']);
        $product->update(['attribute_data' => $data]);

        $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

        preg_match('#<section[^>]*data-pictograms.*?</section>#s', $html, $section);

        expect($section[0] ?? '')->toContain('data-pictogram="zz-test-icon"')
            ->toContain(asset('images/pictograms/zz-test-icon.png'))
            ->toContain('Test icon')
            ->not->toContain('Missing icon')
            ->not->toContain('Bad');
    } finally {
        unlink($icon);
    }
});

/** Sets the `pictograms` attribute of the Ligero product to these `name|Label` entries. */
function setLigeroPictograms(array $entries): void
{
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $data = $product->attribute_data;
    $data['pictograms'] = new ListField($entries);
    $product->update(['attribute_data' => $data]);
}

it('shows only the pictograms the vendor lists, in its order, and not as links', function (): void {
    setLigeroPictograms(['coldinsulated|Cold insulated (CI)', 'ce|CE', 'metalfree|Metal free']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-pictograms.*?</section>#s', $html, $section);
    $section = $section[0] ?? '';

    preg_match_all('#data-pictogram="([^"]+)"#', $section, $names);

    // Exactly the list, in its order: nothing is added from the product's features (Ligero has SRC and a toecap).
    expect($names[1])->toBe(['coldinsulated', 'ce', 'metalfree'])
        ->and($section)->toContain(asset('images/pictograms/coldinsulated.png'))
        ->and($section)->toContain('Cold insulated (CI)')
        ->and($section)->not->toContain('<a ')
        ->and($section)->not->toContain('data-pictogram="slipresistantoutsole"');
});

it('leaves out a listed pictogram that has no icon file, and a malformed entry', function (): void {
    setLigeroPictograms(['ce|CE', 'leather-not-downloaded|Leather', 'bad name|Bad', 'metalfree']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match_all('#data-pictogram="([^"]+)"#', $html, $names);

    expect($names[1])->toBe(['ce'])->and($html)->not->toContain('Leather');
});

it('drops the key points that only repeat the safety standard line, and keeps the rest', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<ul class="mt-6 list-disc[^>]*>.*?</ul>#s', $html, $list);
    $list = $list[0] ?? '';

    // Ligero's points: ESD (a code on the line, so dropped), Metal free (not on the line, so kept), and four more.
    expect($list)->not->toContain('Electrostatic Discharge (ESD)')
        ->and($list)->toContain('Metal free')->toContain('Nano carbon toecap')->toContain('Puncture resistant lightweight')
        ->toContain('3D mesh')->toContain('SJ Foam');
});

it('makes the colour controls at least 44px tall, in 16px type', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match_all('#<button[^>]*aria-pressed[^>]*data-value="[^"]*"[^>]*class="([^"]*)"#s', $html, $buttons);

    expect($buttons[1])->not->toBeEmpty();

    foreach ($buttons[1] as $classes) {
        expect($classes)->toContain('min-h-11')->toContain('text-base');
    }
});

it('keeps the per-size quantity input compact, not a full touch target', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match_all('#<input[^>]*data-size-quantity="[^"]*"[^>]*class="([^"]*)"#s', $html, $quantities);

    expect($quantities[1])->not->toBeEmpty();

    foreach ($quantities[1] as $classes) {
        expect($classes)->toContain('text-sm')->not->toContain('h-11')->not->toContain('text-base');
    }
});

it('makes the quantity field at least 44px tall, in 18px type, on a product with no size option', function (): void {
    CatalogueFactory::product('Plain', [['stock' => 4]]);

    $html = $this->get(route('product', 'test-brand-plain'))->assertOk()->getContent();

    preg_match('#<input[^>]*data-quantity[^>]*class="([^"]*)"#s', $html, $quantity);

    expect($quantity[1] ?? '')->toContain('h-11')->toContain('text-lg');
});

it('shows no pictograms block when the vendor lists none, however many features the product has', function (): void {
    $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->assertDontSee('data-pictograms', false);
});

it('has the icon files of the vendor set committed', function (): void {
    foreach (['ce', 'safetytoecap', 'scuffcap', 'punctureresistant', 'slipresistantoutsole', 'heelenergyabsorption', 'oilandfuelresistantoutsole', 'metalfree', 'lightweight', 'waterpenetrationandabsorption', 'electrostaticdischarge35', 'coldinsulated', '3fitsystem', 'individualorthopedicsolutions'] as $name) {
        expect(is_file(public_path("images/pictograms/{$name}.png")))->toBeTrue("{$name}.png is missing");
    }
});

it('offers the English product sheet for the chosen colour, and no other document', function (): void {
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $directory = storage_path('app/private/fixture-placeholders');

    if (! is_dir($directory)) {
        mkdir($directory, 0755, true);
    }

    foreach ([['Navy', 'product_sheet', 'LIGERO_NAV_en'], ['Black', 'product_sheet', 'LIGERO_BLK_en'], ['Navy', 'certificate', 'LIGERO_CERT']] as [$colour, $type, $name]) {
        $file = $directory.'/'.$name.'.pdf';
        file_put_contents($file, "%PDF-1.4\n%%EOF\n");

        $product->addMedia($file)
            ->withCustomProperties(['type' => $type, 'colour' => $colour, 'language' => 'en'])
            ->toMediaCollection('documents');
    }

    $navy = $this->get(route('product', 'safety-jogger-ligero').'?colour=navy')->assertOk()->getContent();
    $black = $this->get(route('product', 'safety-jogger-ligero').'?colour=black')->assertOk()->getContent();

    preg_match('#<p[^>]*data-product-sheet.*?</p>#s', $navy, $navyLink);
    preg_match('#<p[^>]*data-product-sheet.*?</p>#s', $black, $blackLink);

    // A red button, the same size as Compare and Add to favourites, with a PDF icon.
    expect($navyLink[0] ?? '')->toContain('data-pdf-icon')->toContain('bg-danger')->toContain('text-white')->toContain('rounded-md')
        ->and($navyLink[0] ?? '')->toContain('LIGERO_NAV_en')->toContain('Download Product Sheet, Navy')->not->toContain('LIGERO_BLK_en')
        ->and($blackLink[0] ?? '')->toContain('LIGERO_BLK_en')->toContain('Download Product Sheet, Black')
        // A certificate is a download too, and downloads other than the product sheet are not shown.
        ->and($navy)->not->toContain('LIGERO_CERT');
});

it('shows no product sheet link when the product has none', function (): void {
    $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->assertDontSee('data-product-sheet', false);
});

it('always puts the main gallery image on a white background', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<div class="([^"]*)" data-gallery-frame>#', $html, $frame);

    expect($frame[1] ?? '')->toContain('bg-white')->not->toContain('bg-surface-muted');
});

it('keeps 5px of space round each gallery thumbnail', function (): void {
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $directory = storage_path('app/private/fixture-placeholders');

    foreach (['detail', 'outsole'] as $role) {
        $product
            ->addMedia(app(PlaceholderImageGenerator::class)->generate("Ligero Navy {$role} pad", '394656', $directory, 240))
            ->withCustomProperties(['colour' => 'Navy', 'role' => $role, 'primary' => false])
            ->toMediaCollection(config('lunar.media.collection'));
    }

    $html = $this->get(route('product', 'safety-jogger-ligero').'?colour=navy')->assertOk()->getContent();

    preg_match_all('#<button[^>]*data-gallery-thumb.*?</button>#s', $html, $thumbs);

    expect($thumbs[0])->not->toBeEmpty();

    foreach ($thumbs[0] as $thumb) {
        expect($thumb)->toContain('p-[5px]');
    }
});

it('lays the page out as an image column at half the width, a rule, then the description and specification 50 / 50', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    // The top: the image column and the buy box, two equal columns.
    expect($html)->toContain('<div class="grid gap-8 lg:grid-cols-2" data-product-top>')
        // Under it, a rule across the container and then two equal columns.
        ->and($html)->toContain('<hr class="my-10 border-border" data-product-rule>')
        ->and($html)->toContain('<div class="grid gap-10 lg:grid-cols-2" data-product-details>')
        ->and(strpos($html, 'id="product-heading"'))->toBeLessThan(strpos($html, 'data-product-rule'))
        ->and(strpos($html, 'data-product-rule'))->toBeLessThan(strpos($html, 'data-product-details'))
        // Description on the left, specification on the right, both after the rule.
        ->and(strpos($html, 'data-product-details'))->toBeLessThan(strpos($html, 'data-description'))
        ->and(strpos($html, 'data-description'))->toBeLessThan(strpos($html, 'data-specification'));
});

it('puts the video the full width of the container under the product details, and shows no video block for a product without one', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    // Ligero has a video: after the product details, not narrowed to a column, and only once.
    expect($html)->toContain('data-video')->not->toMatch('#<section[^>]*class="[^"]*max-w-[^"]*"[^>]*data-video>#')
        ->and(strpos($html, 'data-specification'))->toBeLessThan(strpos($html, 'data-video'))
        ->and($html)->toContain('<h2 id="video-heading" class="text-xl font-bold">Product video</h2>')
        ->and(substr_count($html, '<iframe'))->toBe(1);

    $this->get(route('product', 'gbs-eva'))->assertOk()->assertDontSee('data-video', false)->assertDontSee('<iframe', false);
});

it('keeps 10px of space round the main gallery image', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<img[^>]*data-gallery-main[^>]*>#', $html, $image);

    expect($image[0] ?? '')->toContain('object-contain')->toContain('p-2.5');
});

it('only suggests products from the same category', function (): void {
    SearchIndex::use();

    $section = relatedSection($this->get(route('product', 'gbs-eva'))->assertOk()->getContent());

    expect($section)->toContain(relatedTestUrl('Exeter Slipper'))
        ->and($section)->not->toContain(relatedTestUrl('LIGERO'))
        ->and($section)->not->toContain(route('product', 'gbs-eva'));
});

it('puts the vendor links first and tops the list up from the category', function (): void {
    SearchIndex::use();
    app(FixtureCatalogueSeeder::class)->run(base_path('tests/Fixtures/related-products.json'));

    // The seeder indexes what it creates, and the test index outlives the database rollback while other tests count what is in
    // it: the two products are taken out of the index again whatever happens.
    $ids = Url::query()->where('slug', 'like', 'safety-jogger-duplicate%')->pluck('element_id')->all();

    try {
        $section = relatedSection($this->get(route('product', 'safety-jogger-duplicate'))->assertOk()->getContent());

        expect($section)->toContain(route('product', 'safety-jogger-duplicate-2'))
            ->and(strpos($section, route('product', 'safety-jogger-duplicate-2')))->toBeLessThan(strpos($section, relatedTestUrl('FS65')))
            ->and(substr_count($section, 'data-related-product='))->toBeLessThanOrEqual(6);
    } finally {
        app(Client::class)->index((new Product)->searchableAs())->deleteDocuments($ids);
        SearchIndex::settle();
    }
});

it('chooses the related products once, so picking a colour does not search again', function (): void {
    SearchIndex::use();

    $component = Livewire::test(ProductPage::class, ['slug' => 'safety-jogger-ligero']);
    $ids = $component->get('relatedIds');

    expect($ids)->not->toBe([]);

    // From here on the index would fail, and the section still renders from the ids chosen on mount.
    $this->app->instance(Client::class, new Client('http://127.0.0.1:1'));

    $component->call('choose', 'colour', 'black')->assertSee('Related products')->assertSet('relatedIds', $ids);
});

it('still shows the page, without the section, when the search index cannot be reached', function (): void {
    $this->app->instance(Client::class, new Client('http://127.0.0.1:1'));

    $this->get(route('product', 'gbs-eva'))->assertOk()->assertDontSee('Related products');
});

it('does not embed a video from an unexpected host', function (): void {
    $product = Product::query()->whereHas('urls', fn ($query) => $query->where('slug', 'gbs-eva'))->sole();
    $data = $product->attribute_data;
    $data['video_url'] = new Text('https://evil.example/embed/abc');
    $product->update(['attribute_data' => $data]);

    $this->get(route('product', 'gbs-eva'))->assertOk()->assertDontSee('<iframe', false);
});

it('plays a vendor video that is a direct MP4 file in a player, not a frame', function (): void {
    $product = Product::query()->whereHas('urls', fn ($query) => $query->where('slug', 'gbs-eva'))->sole();
    $data = $product->attribute_data;
    $data['video_url'] = new Text('https://blackrockworkwear.com/storage/app/uploads/public/601/816/276/clip.mp4');
    $product->update(['attribute_data' => $data]);

    $html = $this->get(route('product', 'gbs-eva'))->assertOk()->getContent();

    expect($html)->toContain('data-video-vendor')
        ->and($html)->toContain('<source src="https://blackrockworkwear.com/storage/app/uploads/public/601/816/276/clip.mp4#t=1" type="video/mp4">')
        ->and($html)->toContain('>Product video</h2>')
        ->and($html)->not->toContain('<iframe');
});

it('lets the customer choose a thumbnail to show in the main frame', function (): void {
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $directory = storage_path('app/private/fixture-placeholders');

    foreach (['detail', 'outsole'] as $role) {
        $product
            ->addMedia(app(PlaceholderImageGenerator::class)->generate("Ligero Navy {$role}", '394656', $directory, 240))
            ->withCustomProperties(['colour' => 'Navy', 'role' => $role, 'primary' => false])
            ->toMediaCollection(config('lunar.media.collection'));
    }

    $html = $this->get(route('product', 'safety-jogger-ligero').'?colour=navy')->assertOk()->getContent();

    preg_match('#<section[^>]*data-testid="gallery".*?</section>#s', $html, $gallery);
    preg_match_all('#<button[^>]*data-gallery-thumb="(\d)"[^>]*>#s', $gallery[0], $thumbs);

    // One button per image, each selecting its own index.
    expect($thumbs[1])->toBe(['0', '1', '2'])
        ->and($thumbs[0][1])->toContain('x-on:click="active = 1"')
        ->and($thumbs[0][2])->toContain('aria-label="Show image 3 of 3: outsole view"')
        // The first image is the one shown, with or without JavaScript.
        ->and($thumbs[0][0])->toContain('aria-current="true"')
        ->and($gallery[0])->toContain('x-bind:src="images[active]"')
        ->and(substr_count($gallery[0], '/conversions/'))->toBeGreaterThanOrEqual(4);

    // The main frame can show every image of the colour, and only those.
    // The medium rendition of all three is in the gallery's data, plus the
    // one in the main frame's own src.
    preg_match('#x-data="([^"]*)"#', $gallery[0], $data);

    expect($data[1])->toContain('active: 0')
        ->and(substr_count(html_entity_decode($data[1], ENT_QUOTES), '-medium.'))->toBe(3);

    // Black has a single image: no thumbnails, and a different gallery key,
    // so choosing a colour starts on that colour's first image.
    $black = $this->get(route('product', 'safety-jogger-ligero').'?colour=black')->getContent();
    preg_match('#<section[^>]*data-testid="gallery"[^>]*>#s', $black, $blackGallery);
    preg_match('#<section[^>]*data-testid="gallery"[^>]*>#s', $html, $navyGallery);
    preg_match('#wire:key="(gallery-\d+)"#', $blackGallery[0], $blackKey);
    preg_match('#wire:key="(gallery-\d+)"#', $navyGallery[0], $navyKey);

    expect($black)->not->toContain('data-gallery-thumb')
        ->and($blackKey[1])->not->toBe($navyKey[1]);
});

/**
 * The add to cart button: whether it is disabled, and what it says.
 *
 * @return array{disabled: bool, label: string}
 */
function addButton(string $html): array
{
    preg_match('#<button[^>]*data-add-to-cart[^>]*>(.*?)</button>#s', $html, $button);

    return [
        // The attribute, not the `disabled:` utility classes.
        'disabled' => preg_match('#\sdisabled(?![:\w-])#', explode('>', $button[0])[0]) === 1,
        'label' => trim($button[1]),
    ];
}

it('is never disabled for a sized product: each row validates on its own when the form is submitted', function (): void {
    $component = Livewire::test(ProductPage::class, ['slug' => 'safety-jogger-ligero']);

    expect(addButton($component->html()))->toBe(['disabled' => false, 'label' => 'Add to cart']);
});

it('puts Compare and Add to favourites side by side under the gallery, the same size, the second outlined', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<label[^>]*compare-button[^>]*>#s', $html, $compare);
    preg_match('#<button[^>]*data-favourite-button[^>]*>#s', $html, $favourite);

    // The cart button sits inside its own form, after the size table.
    expect($html)->toMatch('#<form[^>]*wire:submit="addToCart"[^>]*id="add-to-cart-form"#')
        ->and(strpos($html, 'id="add-to-cart-form"'))->toBeLessThan(strpos($html, 'data-add-to-cart'))
        ->and(strpos($html, 'data-add-to-cart'))->toBeLessThan(strpos($html, '</form>', strpos($html, 'id="add-to-cart-form"')))
        // Compare and Add to favourites share a row under the gallery (each in a flex-1 cell), the same font size and padding, both full width.
        ->and($html)->toContain('class="mt-5 flex gap-3" data-gallery-actions')
        ->and($compare[0] ?? '')->toContain('px-[0.825rem] py-[0.55rem] text-[0.9625rem]')->toContain('w-full')
        ->and($favourite[0] ?? '')->toContain('px-[0.825rem] py-[0.55rem] text-[0.9625rem]')->toContain('w-full')
        // The favourites button is outlined: a teal border and no fill. Compare is filled teal.
        ->and($favourite[0] ?? '')->toContain('border-2 border-brand-teal')->not->toContain('bg-brand-teal')
        ->and($compare[0] ?? '')->toContain('bg-brand-teal')
        // Compare first, favourites after it, in one row under the gallery, before the buy box.
        ->and(strpos($html, 'data-gallery-actions'))->toBeLessThan(strpos($html, 'compare-button'))
        ->and(strpos($html, 'compare-button'))->toBeLessThan(strpos($html, 'data-favourite-button'))
        ->and(strpos($html, 'data-favourite-button'))->toBeLessThan(strpos($html, 'data-add-to-cart'));
});

it('rejects a quantity that is not a whole number of 1 or more, against that row only', function (string $quantity): void {
    $component = Livewire::test(ProductPage::class, ['slug' => 'safety-jogger-ligero'])
        ->set('sizeQuantities.8', $quantity)
        ->call('addToCart');

    $component
        ->assertSet('added', false)
        ->assertSee('Enter a whole number, 1 or more.')
        ->assertSeeHtml('aria-invalid="true"');
})->with(['0', '-2', '1.5', 'abc', '9999999']);

it('does not allow more than the stock of a size, but still adds whatever else was entered', function (): void {
    // FS65 in size 6 has 3 in stock; size 5 has 1.
    $component = Livewire::test(ProductPage::class, ['slug' => 'amblers-safety-fs65'])
        ->set('sizeQuantities.6', '4')
        ->set('sizeQuantities.5', '1')
        ->call('addToCart');

    $component
        ->assertSet('added', true)
        ->assertSet('addedQuantity', 1)
        ->assertSee('Only 3 available in this size.')
        ->assertSeeHtml('data-max="3"');

    // Size 5 went in, and now shows what is in the cart; size 6 is left as typed, for the customer to correct.
    expect($component->get('sizeQuantities'))->toBe(['6' => '4', '5' => '1']);

    // Size 5 is resubmitted unchanged alongside it (it already matches the cart, so this is a no-op), so the total added this time is 3 (size 6) + 1 (size 5, unchanged).
    $component->set('sizeQuantities.6', '3')->call('addToCart')->assertSet('addedQuantity', 4);
});

it("shows each row's own stock figure, red when low or out, navy otherwise, and uses it as that row's max", function (): void {
    $html = $this->get(route('product', 'amblers-safety-fs65'))->getContent();

    preg_match('#<tr[^>]*data-size-row="6"[^>]*>.*?</tr>#s', $html, $sixRow);
    preg_match('#<tr[^>]*data-size-row="5"[^>]*>.*?</tr>#s', $html, $fiveRow);

    // Size 6: 3 in stock, low stock, red; its input's max is 3.
    expect($sixRow[0] ?? '')->toContain('3 available')->toContain('text-danger')->toContain('data-max="3"')
        // Size 5: 1 in stock, also low and red.
        ->and($fiveRow[0] ?? '')->toContain('1 available')->toContain('text-danger')->toContain('data-max="1"');
});

it("shows a row's stock figure in navy, with no red, when there is plenty in stock", function (): void {
    // LIGERO size 8 is well above the low-stock line.
    $html = $this->get(route('product', 'safety-jogger-ligero'))->getContent();

    preg_match('#<tr[^>]*data-size-row="8"[^>]*>.*?</tr>#s', $html, $row);

    expect($row[0] ?? '')->toContain('text-brand-navy')->not->toContain('text-danger')
        ->and($row[0])->toMatch('/\d+ available/');
});

it('says out of stock in a row with none, and disables its input with no data-max', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero').'?colour=black')->getContent();

    preg_match('#<tr[^>]*data-size-row="10"[^>]*>.*?</tr>#s', $html, $row);

    expect($row[0] ?? '')->toContain('Out of stock')
        ->and($row[0])->not->toMatch('/<input[^>]*data-size-quantity[^>]*data-max=/s')
        ->and($row[0])->toMatch('#<input(?=[^>]*\sdisabled)[^>]*data-size-quantity="10"#s');
});

it('shows a labelled quantity field that starts empty, on a product with no size option', function (): void {
    CatalogueFactory::product('Plain', [['stock' => 4]]);

    $html = $this->get(route('product', 'test-brand-plain'))->assertOk()->getContent();

    preg_match('#<input[^>]*data-quantity[^>]*>#s', $html, $input);

    expect($html)->toContain('<label for="quantity"')
        ->and($input[0])->toContain('type="number"')
        ->and($input[0])->toContain('min="1"')
        ->and($input[0])->not->toContain('value=')
        ->and($input[0])->not->toContain('aria-invalid');
});

it('says out of stock in the stock line when nothing is in stock, and still rejects a row entered by hand', function (): void {
    $html = $this->get(route('product', 'maxguard-sx310'))->getContent();

    preg_match('#<p[^>]*data-testid="stock"[^>]*>(.*?)</p>#s', $html, $stock);

    expect(trim($stock[1] ?? ''))->toBe('Out of stock');

    Livewire::test(ProductPage::class, ['slug' => 'maxguard-sx310'])
        ->set('sizeQuantities.8', '1')
        ->call('addToCart')
        ->assertSet('added', false)
        ->assertSee('Out of stock.');
});

it('links to the size guide above the size table', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<div[^>]*data-size-table-wrap[^>]*>.*?</table>#s', $html, $wrap);

    expect($wrap[0] ?? '')->toContain('href="'.route('size-guide').'"')
        ->and($wrap[0])->toContain('data-size-guide-link');
});

/**
 * @param  list<string>  $codes
 * @param  list<string>  $keyPoints
 */
function setLigeroFeatures(array $codes, array $keyPoints = []): void
{
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $data = $product->attribute_data;
    $data['features'] = new ListField($codes);
    $data['key_points'] = new ListField($keyPoints);
    $product->update(['attribute_data' => $data]);
}

it('shows a Key features tile for each feature the product has, in the vendor wording', function (): void {
    // The vendor's key points decide the order of the ones they name (Nano carbon toecap is not a code at all); the codes add SR and ESD.
    setLigeroFeatures(['ESD', 'HRO', 'SRC', 'METAL_FREE'], ['Nano carbon toecap', 'Metal free', 'Not a feature']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-key-features.*?</section>#s', $html, $section);
    $section = $section[0] ?? '';

    preg_match_all('#data-key-feature="([^"]+)"#', $section, $tiles);

    expect($tiles[1])->toBe(['nano_carbon_toecap', 'metal_free', 'src', 'esd', 'heat_resistant_outsole'])
        ->and($section)->toContain('Key features')
        ->and($section)->toContain('SRC slip resistance')
        ->and($section)->toContain('SRC slip resistant soles pass both SRA and SRB slip resistant tests.')
        ->and($section)->toContain('The outsole resists high temperatures up to 300°C.')
        ->and($section)->toContain('Ultralight high-tech material, metalfree with no thermal or electrical conductivity.')
        ->and($section)->toContain(asset('images/features/src.png'))
        ->and($section)->not->toContain('Scuff cap');
});

it('leaves out a tile whose picture is not in the folder yet', function (): void {
    // 3D mesh is named by the vendor, but its picture has not been added.
    setLigeroFeatures([], ['3D mesh', 'Metal free']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match_all('#data-key-feature="([^"]+)"#', $html, $tiles);

    expect($tiles[1])->toBe(['metal_free'])->and($html)->not->toContain('Three-dimensional produced distance mesh');
})->skip(fn (): bool => is_file(public_path('images/features/3d_mesh.png')), 'the 3D mesh picture has been added');

it('gives a winter boot its warm lining, cold insulated and antistatic tiles from the vendor key points', function (): void {
    // As on Safety Jogger's Alaska: the key points name them, and some are also codes.
    setLigeroFeatures(['SR', 'SC', 'LG', 'FO', 'CI'], ['S3', 'SRC slip resistance', 'Cold insulated (CI)', 'Warm lining', 'Water resistant Upper (WRU)', 'Antistatic']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match_all('#data-key-feature="([^"]+)"#', $html, $tiles);

    // Water resistant upper has no picture file yet, so it is left out; the rest follow the vendor's order.
    // SR and SRC are one tile (SRC), and the codes add ladder grip and oil and fuel.
    expect($tiles[1])->toContain('src', 'cold_insulated', 'warm_lining', 'antistatic', 'scuff_cap', 'ladder_grip', 'oil_fuel_resistant')
        ->not->toContain('sr')
        ->and($html)->toContain('Keeps your feet warm and dry in cold environments.');
});

it('shows no Key features block when the product has none of the featured codes or key points', function (): void {
    // P and M now have tiles of their own, so use codes that have none.
    setLigeroFeatures(['XX', 'YY']);

    $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->assertDontSee('data-key-features', false);
});

it('has the Key features pictures committed', function (): void {
    foreach (['metal_free', 'sr', 'src', 'electrostatic_discharge', 'antistatic', 'scuff_cap', 'cold_insulated', 'heat_resistant_outsole', 'ladder_grip', 'oil_fuel_resistant', 'warm_lining', 'breathable_upper', 'nano_carbon_toecap'] as $name) {
        expect(is_file(public_path("images/features/{$name}.png")))->toBeTrue("{$name}.png is missing");
    }
});

it('gives Key features to footwear of another brand as well, from its key points and codes', function (): void {
    setLigeroFeatures(['SRC', 'WR'], ['Antistatic']);

    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $product->update(['brand_id' => Brand::query()->create(['name' => 'Another Brand'])->id]);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match_all('#data-key-feature="([^"]+)"#', $html, $tiles);

    expect($tiles[1])->toBe(['antistatic', 'src', 'waterproof']);
});

it('gives no Key features to a product that is not footwear', function (): void {
    setLigeroFeatures(['SRC', 'WR'], ['Antistatic']);

    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $product->collections()->detach();

    $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->assertDontSee('data-key-features', false);
});

/**
 * @param  list<string>  $names
 */
function addLigeroVideos(array $names): void
{
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $directory = storage_path('app/private/fixture-placeholders');

    if (! is_dir($directory)) {
        mkdir($directory, 0755, true);
    }

    foreach ($names as $name) {
        $file = $directory.'/'.$name.'.mp4';
        file_put_contents($file, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom");

        $product->addMedia($file)->toMediaCollection(ProductMediaDefinitions::VIDEOS);
    }
}

it('shows videos uploaded in the admin under the vendor video, in their order, with a plural heading', function (): void {
    addLigeroVideos(['first-upload', 'second-upload']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match_all('#data-video-(vendor|uploaded)#', $html, $order);
    preg_match_all('#<source src="([^"]+)" type="video/mp4">#', $html, $sources);

    // The vendor's own video first, then the uploads in the order they were added.
    expect($order[1])->toBe(['vendor', 'uploaded', 'uploaded'])
        ->and($sources[1])->toHaveCount(2)
        ->and($sources[1][0])->toContain('first-upload')->and($sources[1][1])->toContain('second-upload')
        ->and($html)->toContain('>Product videos</h2>')
        ->and($html)->toContain('<video controls preload="metadata"');
});

it('shows an uploaded video on a product that has no vendor video', function (): void {
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $data = $product->attribute_data;
    $data['video_url'] = new Text('');
    $product->update(['attribute_data' => $data]);

    addLigeroVideos(['only-upload']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    expect($html)->toContain('data-video-uploaded')->not->toContain('data-video-vendor')->not->toContain('<iframe')
        ->and($html)->toContain('>Product video</h2>');
});

function addLigeroVideoLinks(array $urls): void
{
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;

    foreach ($urls as $position => $url) {
        $product->videoLinks()->create(['url' => $url, 'position' => $position]);
    }
}

it('shows the videos added by web address after the vendor video and the uploads, in their order', function (): void {
    addLigeroVideos(['first-upload']);
    addLigeroVideoLinks([
        'https://cdn.example.com/clips/toecaps.mp4',
        'https://youtu.be/dQw4w9WgXcQ',
        'https://vimeo.com/76979871',
    ]);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match_all('#data-video-(vendor|uploaded|linked)#', $html, $order);

    expect($order[1])->toBe(['vendor', 'uploaded', 'linked', 'linked', 'linked'])
        ->and($html)->toContain('>Product videos</h2>')
        ->and($html)->toContain('<source src="https://cdn.example.com/clips/toecaps.mp4#t=1" type="video/mp4">')
        ->and($html)->toContain('src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ"')
        ->and($html)->toContain('src="https://player.vimeo.com/video/76979871"')
        // The links are in the order set by position, whatever order they were saved in.
        ->and(strpos($html, 'toecaps.mp4'))->toBeLessThan(strpos($html, 'youtube-nocookie.com/embed/dQw4w9WgXcQ'))
        ->and(strpos($html, 'youtube-nocookie.com/embed/dQw4w9WgXcQ'))->toBeLessThan(strpos($html, 'player.vimeo.com'));
});

it('shows a video added by web address on a product with no other video', function (): void {
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $data = $product->attribute_data;
    $data['video_url'] = new Text('');
    $product->update(['attribute_data' => $data]);

    addLigeroVideoLinks(['https://www.youtube.com/watch?v=dQw4w9WgXcQ']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    expect($html)->toContain('data-video-linked')->not->toContain('data-video-vendor')->not->toContain('data-video-uploaded')
        ->and($html)->toContain('>Product video</h2>')
        ->and($html)->toContain('youtube-nocookie.com/embed/dQw4w9WgXcQ');
});

it('leaves out a saved video address that is not a YouTube, Vimeo or MP4 or WebM link', function (): void {
    addLigeroVideoLinks(['https://evil.example/embed/abc', 'javascript:alert(1)', 'https://youtu.be/dQw4w9WgXcQ']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    expect($html)->not->toContain('evil.example')->not->toContain('javascript:alert')
        ->and(substr_count($html, 'data-video-linked'))->toBe(1);
});

it('shows no video block on a product with no video links and no other videos', function (): void {
    $this->get(route('product', 'gbs-eva'))->assertOk()->assertDontSee('data-video-linked', false);
});

it('shows each video file\'s frame one second in before it is played, and leaves an address that names its own time alone', function (): void {
    addLigeroVideos(['first-upload']);
    addLigeroVideoLinks(['https://cdn.example.com/clips/a.mp4', 'https://cdn.example.com/clips/b.webm#t=5']);

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match_all('#<source src="([^"]+)" type="video/(?:mp4|webm)">#', $html, $sources);

    // The upload, then the two links: one second in, one second in, and the address that already said five seconds.
    expect($sources[1])->toHaveCount(3)
        ->and($sources[1][0])->toContain('first-upload')->toEndWith('#t=1')
        ->and($sources[1][1])->toBe('https://cdn.example.com/clips/a.mp4#t=1')
        ->and($sources[1][2])->toBe('https://cdn.example.com/clips/b.webm#t=5');
});
