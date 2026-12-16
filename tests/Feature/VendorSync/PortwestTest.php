<?php

declare(strict_types=1);

use App\Domain\Catalogue\Collections\CategoryTree;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use App\Domain\VendorSync\Images\ProductSheetSync;
use App\Domain\VendorSync\Import\DraftReason;
use App\Domain\VendorSync\Models\VendorProduct;
use App\Domain\VendorSync\Normalisers\Money;
use App\Domain\VendorSync\Portwest\PortwestPage;
use App\Domain\VendorSync\Portwest\PortwestPageFetcher;
use App\Domain\VendorSync\Portwest\PortwestSizes;
use App\Domain\VendorSync\Portwest\PortwestSource;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\VendorSync;

/*
 * The one-off Portwest import (code PW): the page parser, the size ranges, the snapshot fetcher, the source and the mapper. The pages
 * in tests/Fixtures/VendorSync/Portwest/pages are trimmed copies of real portwest.com product pages (ES460 yellow, FW95, A174); the
 * product table is the real config. No test ever calls the live site.
 */

beforeEach(function (): void {
    VendorSync::boot();
    config()->set('vendorsync.markup', '1.5');
    config()->set('vendorsync.vendors.PW.markup', null);
    config()->set('vendorsync.portwest.web.path', VendorSync::path('portwest-web'));
    config()->set('vendorsync.portwest.web.throttle_ms', 0);
});

function pwHtml(string $name): string
{
    return (string) file_get_contents(VendorSync::fixture("Portwest/pages/{$name}.html"));
}

/** @return array<string, mixed> */
function pwPage(string $code, string $colour): array
{
    return PortwestPage::parse(pwHtml("{$code}-{$colour}"), "https://www.portwest.com/products/view/{$code}/{$colour}");
}

/**
 * The record `PortwestSource` builds for a style, with the pages given (a colour code => a parsed page or null).
 *
 * @param  array<string, array<string, mixed>|null>  $pages
 */
function pwRecord(string $code, array $pages): RawRecord
{
    return new RawRecord($code, ['item' => config("vendorsync.portwest.products.{$code}"), 'pages' => $pages]);
}

describe('the page parser', function (): void {
    it('reads a clothing page', function (): void {
        $page = pwPage('ES460', 'YER');

        expect($page['code'])->toBe('ES460')
            ->and($page['colour_code'])->toBe('YER')
            ->and($page['colour'])->toBe('Yellow')
            ->and($page['name'])->toBe('Essential Hi-Vis Winter Traffic Jacket')
            ->and($page['size_range'])->toBe('XS - 6XL')
            ->and($page['description'])->toStartWith('Hard-wearing, functional and packed full of features')
            ->and($page['features'])->toContain('Waterproof with taped seams preventing water penetration')
            ->and($page['standards'])->toBe([
                'EN ISO 20471 Class 3',
                'RIS 3279 TOM Issue 2 (Orange Only)',
                'EN 343 Class 3:1 X',
                'EN 342 0.345 (M².K/W), 2, X',
            ])
            ->and($page['swatches'])->toBe(['ORR', 'YER'])
            ->and($page['fit'])->toBeNull()
            ->and($page['fits'])->toBe([])
            ->and($page['datasheet_url'])->toBe('https://documents.portwest.com/datasheet.php?style=ES460&lang=GB&itemcol=ES460YER')
            ->and($page['images'])->toBe([
                'https://d11ak7fd9ypfb7.cloudfront.net/styles1100px/ES460YER.jpg',
                'https://d11ak7fd9ypfb7.cloudfront.net/styles1100px/ES460YER_R.jpg',
            ]);
    });

    it('reads a footwear page and stops the standards before the documentation links', function (): void {
        $page = pwPage('FW95', 'BKR');

        expect($page['size_range'])->toBe('36 - 49')
            ->and($page['upper'])->toBe('PVC/Nitrile')
            ->and($page['sole'])->toBe('PVC/Nitrile')
            ->and($page['standards'])->toBe([
                'EN ISO 20345:2022 +A1:2024 S5 FO',
                'EN 13832-3: 2018 K O R',
                'AS 2210.3:2019 S5 SRC',
            ])
            ->and($page['images'])->toBe(['https://d11ak7fd9ypfb7.cloudfront.net/styles1100px/FW95BKR.jpg']);
    });

    it('reads the fit of a style made in two fits, and keeps the fit out of the colour', function (): void {
        $regular = pwPage('EST46', 'ORR');
        $short = pwPage('EST46', 'ORS');

        expect($regular['colour'])->toBe('Orange')
            ->and($regular['fit'])->toBe('Regular')
            ->and($regular['size_range'])->toBe('28 - 50')
            ->and($regular['swatches'])->toBe(['ORR', 'YER'])
            ->and($short['colour'])->toBe('Orange')
            ->and($short['fit'])->toBe('Short')
            ->and($short['size_range'])->toBe('28 - 38')
            ->and($short['swatches'])->toBe(['ORS', 'YES'])
            ->and($short['fits'])->toBe(['ORR' => 'Regular', 'ORS' => 'Short']);
    });

    it('returns null for a page with no product heading', function (): void {
        expect(PortwestPage::parse('<html><body>Not found</body></html>', 'https://www.portwest.com/products/view/X/Y'))->toBeNull();
    });
});

describe('size ranges', function (): void {
    it('expands a letter range along the garment scale', function (): void {
        expect(PortwestSizes::expand('XS - 6XL', false))->toBe(['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL', '5XL', '6XL'])
            ->and(PortwestSizes::expand('S - XXXL', false))->toBe(['S', 'M', 'L', 'XL', 'XXL', '3XL'])
            ->and(PortwestSizes::expand('S - 2XL', false))->toBe(['S', 'M', 'L', 'XL', 'XXL']);
    });

    it('steps a footwear range by one and a waist range by two', function (): void {
        expect(PortwestSizes::expand('36 - 39', true))->toBe(['36', '37', '38', '39'])
            ->and(PortwestSizes::expand('28 - 34', false))->toBe(['28', '30', '32', '34']);
    });

    it('keeps one size and never guesses a range it cannot read', function (): void {
        expect(PortwestSizes::expand('M', false))->toBe(['M'])
            ->and(PortwestSizes::expand('', false))->toBe([])
            ->and(PortwestSizes::expand(null, false))->toBe([])
            ->and(PortwestSizes::expand('XL - S', false))->toBe([])
            ->and(PortwestSizes::expand('S - 9XL', false))->toBe([]);
    });
});

describe('the page fetcher', function (): void {
    function pwFakeSite(array $replace = []): void
    {
        $base = 'https://www.portwest.com';

        Http::fake(array_replace([
            $base.'/robots.txt' => Http::response("# content signals only\n"),
            $base.'/products/view/ES460/YER' => Http::response(pwHtml('ES460-YER')),
            $base.'/products/view/FW95/BKR' => Http::response(pwHtml('FW95-BKR')),
            $base.'/products/view/A174/R8R' => Http::response('Gone', 500),
            '*' => Http::response('', 404),
        ], $replace));
    }

    function pwFetcher(): PortwestPageFetcher
    {
        $config = config('vendorsync.portwest');
        $config['products'] = [
            'ES460' => ['colours' => ['YER']],
            'FW95' => ['colours' => ['BKR']],
            'A174' => ['colours' => ['R8R']],
        ];

        return new PortwestPageFetcher(app(Factory::class), $config);
    }

    it('saves each listed page, reports the one that fails and fetches nothing else', function (): void {
        pwFakeSite();

        $result = pwFetcher()->run();

        expect($result['saved'])->toBe(2)
            ->and($result['kept'])->toBe(0)
            ->and(array_keys($result['failed']))->toBe(['https://www.portwest.com/products/view/A174/R8R'])
            ->and(is_file(VendorSync::path('portwest-web/ES460-YER.json')))->toBeTrue()
            ->and(is_file(VendorSync::path('portwest-web/FW95-BKR.json')))->toBeTrue();

        $saved = json_decode((string) file_get_contents(VendorSync::path('portwest-web/FW95-BKR.json')), true);

        expect($saved['size_range'])->toBe('36 - 49')->and($saved)->toHaveKey('fetched_at');

        // The fixture pages offer colours the test list leaves out: they are named, never dropped silently.
        expect($result['unlisted'])->toBe(['ES460' => ['ORR'], 'FW95' => ['GNR', 'WHR', 'YER']]);

        Http::assertSentCount(4);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'sitemap'));
    });

    it('keeps a saved page unless it is told to refresh', function (): void {
        pwFakeSite();
        pwFetcher()->run();

        pwFakeSite();
        $kept = pwFetcher()->run();

        expect($kept['saved'])->toBe(0)->and($kept['kept'])->toBe(2);

        pwFakeSite();
        expect(pwFetcher()->run(refresh: true)['saved'])->toBe(2);
    });

    it('sends its own client name', function (): void {
        pwFakeSite();
        pwFetcher()->run();

        Http::assertSent(fn ($request): bool => $request->hasHeader('User-Agent', 'CatalogueSync/1.0'));
    });

    it('stops when robots.txt does not allow the product pages', function (): void {
        pwFakeSite(['https://www.portwest.com/robots.txt' => Http::response("User-agent: *\nDisallow: /products/\n")]);

        expect(fn () => pwFetcher()->run())->toThrow(SourceAborted::class, 'does not allow');

        Http::assertSentCount(1);
    });
});

describe('the source', function (): void {
    it('refuses to run before any page is saved', function (): void {
        expect(fn () => (new PortwestSource(config('vendorsync.portwest')))->fetch())->toThrow(SourceAborted::class, 'vendorsync:portwest-pages');
    });

    it('gives one record per listed style, with the page of each colour and null for one not saved', function (): void {
        File::ensureDirectoryExists(VendorSync::path('portwest-web'));
        File::put(VendorSync::path('portwest-web/FW95-BKR.json'), json_encode(pwPage('FW95', 'BKR') + ['fetched_at' => '2026-12-16T08:00:00+00:00']));

        $batch = (new PortwestSource(config('vendorsync.portwest')))->fetch();
        $records = collect($batch->records)->keyBy('externalId');

        expect($batch->total)->toBe(10)
            ->and($records)->toHaveCount(10)
            ->and($records['FW95']->payload['pages']['BKR']['name'])->toBe('Steel PVC Wellington S5 FO')
            ->and($records['FW95']->payload['pages']['BKR'])->not->toHaveKey('fetched_at')
            ->and($records['FW57']->payload['pages']['BKR'])->toBeNull()
            ->and($records['FW95']->payload['item']['cost'])->toBe('10.75');
    });

    it('lists the ten styles of the client table, each with a colour, a cost and a contract category', function (): void {
        $products = config('vendorsync.portwest.products');

        expect($products)->toHaveCount(10);

        foreach ($products as $code => $item) {
            expect($item['colours'])->not->toBeEmpty()
                ->and(Money::toPence($item['cost']))->toBeGreaterThan(0)
                ->and(CategoryTree::productType($item['collection']))->toBeString();
        }
    });
});

describe('the mapper', function (): void {
    it('maps a safety wellington: class and features from the EN ISO 20345 line, UK sizes from Portwest\'s chart', function (): void {
        $result = app('vendorsync.mapper.PW')->map(pwRecord('FW95', ['BKR' => pwPage('FW95', 'BKR')]));
        $p = $result->product;

        expect($result->error)->toBeNull()
            ->and($p->label)->toBe('Steel PVC Wellington S5 FO [FW95]')
            ->and($p->brand)->toBe('Portwest')
            ->and($p->productType)->toBe('safety-footwear')
            ->and($p->collections)->toBe(['safety-wellingtons'])
            ->and($p->safetyClass)->toBe('S5')
            ->and($p->features)->toBe(['FO'])
            ->and($p->standards)->toBe(['EN ISO 20345:2022', 'EN 13832-3:2018 K O R', 'AS 2210.3:2019 S5 SRC'])
            ->and($p->toecap)->toBe('Steel')
            ->and($p->midsole)->toBe('Steel')
            ->and($p->upper)->toBe('PVC/Nitrile')
            ->and($p->outsole)->toBe('PVC/Nitrile')
            ->and($p->cut)->toBe('High')
            ->and($p->fastening)->toBe('Slip On')
            ->and($p->keyPoints)->toHaveCount(10)
            ->and($p->draftReasons)->toBe([])
            ->and($p->images)->toHaveCount(1)
            ->and($p->images[0]->role)->toBe('main')
            ->and($p->images[0]->colour)->toBe('Black');

        $variants = collect($p->variants)->keyBy('vendorSize');

        // EU 36 to 49 is 14 sizes. Portwest's chart: EU 36 is UK 3 (not 3.5) and EU 49 is UK 14 (not 13.5).
        expect($variants)->toHaveCount(14)
            ->and($variants['36']->shoeSize)->toBe('3')
            ->and($variants['36']->euSize)->toBe('36')
            ->and($variants['49']->shoeSize)->toBe('14')
            ->and($variants['43']->shoeSize)->toBe('9')
            ->and($variants['43']->sku)->toBe('PW-FW95BKR-43')
            ->and($variants['43']->vendorSku)->toBe('FW95BKR-43')
            ->and($variants['43']->sizeOptionHandle)->toBe('shoe_size')
            ->and($variants['43']->taxClass)->toBe('zero-protective')
            ->and($variants['43']->ean)->toBeNull();
    });

    it('prices at the vendor cost times the markup, ex VAT, with no compare price', function (): void {
        $p = app('vendorsync.mapper.PW')->map(pwRecord('FW95', ['BKR' => pwPage('FW95', 'BKR')]))->product;

        // The client's table: 10.75 distributor price. 1.5 markup is 16.125, rounded half up to 16.13.
        expect($p->variants[0]->costPrice)->toBe(1075)
            ->and($p->variants[0]->price)->toBe(1613)
            ->and($p->variants[0]->comparePrice)->toBeNull()
            ->and($p->variants[0]->sellable)->toBeTrue();

        config()->set('vendorsync.vendors.PW.markup', '2');
        $doubled = app('vendorsync.mapper.PW')->map(pwRecord('FW95', ['BKR' => pwPage('FW95', 'BKR')]))->product;

        expect($doubled->variants[0]->price)->toBe(2150);
    });

    it('gives every variant a stock quantity from 40 to 100 that is the same on every run', function (): void {
        $mapper = app('vendorsync.mapper.PW');
        $first = $mapper->map(pwRecord('ES460', ['YER' => pwPage('ES460', 'YER')]))->product->variants;
        $again = $mapper->map(pwRecord('ES460', ['YER' => pwPage('ES460', 'YER')]))->product->variants;
        $stock = array_map(fn ($variant): int => $variant->vendorStock, $first);

        expect(min($stock))->toBeGreaterThanOrEqual(40)
            ->and(max($stock))->toBeLessThanOrEqual(100)
            ->and(count(array_unique($stock)))->toBeGreaterThan(1)
            ->and($stock)->toBe(array_map(fn ($variant): int => $variant->vendorStock, $again));
    });

    it('maps clothing on the garment scale, standard rated, with no safety class or features', function (): void {
        $result = app('vendorsync.mapper.PW')->map(pwRecord('ES460', ['YER' => pwPage('ES460', 'YER')]));
        $p = $result->product;

        expect($p->productType)->toBe('workwear')
            ->and($p->collections)->toBe(['high-visibility'])
            ->and($p->safetyClass)->toBeNull()
            ->and($p->features)->toBe([])
            ->and($p->toecap)->toBeNull()
            ->and(array_map(fn ($variant): string => $variant->shoeSize, $p->variants))->toBe(['XS', 'S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL', '5XL', '6XL'])
            ->and(collect($p->variants)->pluck('sizeOptionHandle')->unique()->all())->toBe(['garment_size'])
            ->and(collect($p->variants)->pluck('taxClass')->unique()->all())->toBe(['standard'])
            ->and(collect($p->variants)->pluck('euSize')->unique()->all())->toBe([null])
            ->and($p->images)->toHaveCount(2)
            ->and($p->images[1]->role)->toBe('side');
    });

    it('drops page lines that are about the orange colour only when the colour sold is yellow', function (): void {
        $yellow = app('vendorsync.mapper.PW')->map(pwRecord('ES460', ['YER' => pwPage('ES460', 'YER')]))->product;

        expect($yellow->standards)->toBe(['EN ISO 20471 Class 3', 'EN 343 Class 3:1 X', 'EN 342 0.345 (M².K/W), 2, X'])
            ->and(implode(' ', $yellow->keyPoints))->not->toContain('orange only');

        $page = pwPage('ES460', 'YER');
        $page['colour'] = 'Orange';
        $orange = app('vendorsync.mapper.PW')->map(pwRecord('ES460', ['ORR' => $page]))->product;

        expect($orange->standards)->toContain('RIS 3279 TOM Issue 2 (Orange Only)');
    });

    it('keeps the orange-only rail line when orange is one of the colours sold', function (): void {
        $orange = pwPage('ES460', 'YER');
        $orange['colour'] = 'Orange';
        $orange['colour_code'] = 'ORR';

        $p = app('vendorsync.mapper.PW')->map(pwRecord('ES460', ['YER' => pwPage('ES460', 'YER'), 'ORR' => $orange]))->product;

        expect($p->standards)->toContain('RIS 3279 TOM Issue 2 (Orange Only)')
            ->and(collect($p->variants)->pluck('colour')->unique()->values()->all())->toBe(['Yellow', 'Orange'])
            ->and($p->variants)->toHaveCount(20)
            ->and($p->images)->toHaveCount(4);
    });

    it('joins the fit to a trouser waist, and sorts by waist and then by leg', function (): void {
        $result = app('vendorsync.mapper.PW')->map(pwRecord('EST46', ['ORR' => pwPage('EST46', 'ORR'), 'ORS' => pwPage('EST46', 'ORS')]));
        $variants = collect($result->product->variants)->keyBy('sku');

        expect($result->error)->toBeNull()
            ->and($variants)->toHaveCount(18)
            ->and($variants['PW-EST46ORR-30']->shoeSize)->toBe('30 Regular')
            ->and($variants['PW-EST46ORS-30']->shoeSize)->toBe('30 Short')
            ->and($variants['PW-EST46ORS-30']->vendorSize)->toBe('30 Short')
            ->and($variants['PW-EST46ORS-30']->colour)->toBe('Orange')
            ->and($variants['PW-EST46ORS-30']->sizeSort)->toBeLessThan($variants['PW-EST46ORR-30']->sizeSort)
            ->and($variants['PW-EST46ORR-30']->sizeSort)->toBeLessThan($variants['PW-EST46ORR-32']->sizeSort)
            ->and($variants->has('PW-EST46ORS-40'))->toBeFalse();
    });

    it('maps gloves with their letter sizes, the vendor standards and no footwear attributes', function (): void {
        $p = app('vendorsync.mapper.PW')->map(pwRecord('A174', ['R8R' => pwPage('A174', 'R8R')]))->product;

        expect($p->productType)->toBe('gloves')
            ->and($p->collections)->toBe(['gloves'])
            ->and($p->standards)->toBe(['EN ISO 21420:2020 Dexterity 5', 'EN 388:2016 + A1:2018 2121X'])
            ->and(array_map(fn ($variant): string => $variant->shoeSize, $p->variants))->toBe(['S', 'M', 'L', 'XL', 'XXL'])
            ->and($p->variants[0]->costPrice)->toBe(50)
            ->and($p->variants[0]->price)->toBe(75);
    });

    it('reports a size the chart does not know and imports the rest', function (): void {
        $page = pwPage('FW95', 'BKR');
        $page['size_range'] = '48 - 53';

        $result = app('vendorsync.mapper.PW')->map(pwRecord('FW95', ['BKR' => $page]));

        expect(array_map(fn ($variant): string => $variant->vendorSize, $result->product->variants))->toBe(['48', '49', '50', '51', '52'])
            ->and(collect($result->messages)->contains(fn (string $message): bool => str_contains($message, '53')))->toBeTrue();
    });

    it('drafts a product with no sizes it can read, and one with no picture', function (): void {
        $page = pwPage('A174', 'R8R');
        $page['size_range'] = null;
        $page['images'] = [];

        $result = app('vendorsync.mapper.PW')->map(pwRecord('A174', ['R8R' => $page]));

        expect($result->product->variants)->toBe([])
            ->and($result->product->draftReasons)->toContain(DraftReason::NO_SELLABLE_PRICE, DraftReason::NO_IMAGE);
    });

    it('reports an error for a style with no saved page', function (): void {
        $result = app('vendorsync.mapper.PW')->map(pwRecord('FW57', ['BKR' => null]));

        expect($result->product)->toBeNull()
            ->and($result->error)->toContain('vendorsync:portwest-pages');
    });

    it('skips a colour whose page is missing and imports the others', function (): void {
        $result = app('vendorsync.mapper.PW')->map(pwRecord('A174', ['R8R' => pwPage('A174', 'R8R'), 'BKR' => null]));

        expect($result->product->variants)->toHaveCount(5)
            ->and(collect($result->messages)->contains(fn (string $message): bool => str_contains($message, 'no saved page for colour BKR')))->toBeTrue();
    });
});

describe('the datasheets', function (): void {
    /**
     * Imports one style from saved pages, as `vendorsync:catalogue PW` would, listing just the colours given.
     *
     * @param  array<string, array<string, mixed>>  $pages  Colour code => page.
     */
    function pwImportStyle(string $code, array $pages): VendorProduct
    {
        config()->set('vendorsync.portwest.products', [
            $code => array_replace(config("vendorsync.portwest.products.{$code}"), ['colours' => array_keys($pages)]),
        ]);

        File::ensureDirectoryExists(VendorSync::path('portwest-web'));

        foreach ($pages as $colourCode => $page) {
            File::put(VendorSync::path("portwest-web/{$code}-{$colourCode}.json"), json_encode($page));
        }

        VendorSync::import('PW');

        return VendorProduct::query()->where('vendor_product_id', $code)->sole();
    }

    function pwAnswerDatasheets(): void
    {
        Http::fake(['documents.portwest.com/*' => Http::response("%PDF-1.4\n% datasheet\n%%EOF\n", 200, ['Content-Type' => 'application/pdf'])]);
    }

    it('stores the datasheet of a colour as its English product sheet', function (): void {
        $link = pwImportStyle('FW95', ['BKR' => pwPage('FW95', 'BKR')]);
        pwAnswerDatasheets();

        $result = app(ProductSheetSync::class)->sync($link);
        $sheets = $link->product->getMedia('documents');

        expect($result->downloaded)->toBe(1)
            ->and($result->failed)->toBe([])
            ->and($sheets)->toHaveCount(1)
            ->and($sheets->first()->getCustomProperty('type'))->toBe('product_sheet')
            ->and($sheets->first()->getCustomProperty('language'))->toBe('en')
            ->and($sheets->first()->getCustomProperty('colour'))->toBe('Black')
            ->and($sheets->first()->getCustomProperty('source_url'))->toBe('https://documents.portwest.com/datasheet.php?style=FW95&lang=GB&itemcol=FW95BKR')
            ->and($sheets->first()->mime_type)->toBe('application/pdf');
    });

    it('stores one sheet for each colour', function (): void {
        $orange = pwPage('ES460', 'YER');
        $orange['colour'] = 'Orange';
        $orange['colour_code'] = 'ORR';
        $orange['datasheet_url'] = 'https://documents.portwest.com/datasheet.php?style=ES460&lang=GB&itemcol=ES460ORR';

        $link = pwImportStyle('ES460', ['YER' => pwPage('ES460', 'YER'), 'ORR' => $orange]);
        pwAnswerDatasheets();

        app(ProductSheetSync::class)->sync($link);

        expect($link->product->getMedia('documents')->map(fn ($media): ?string => $media->getCustomProperty('colour'))->sort()->values()->all())->toBe(['Orange', 'Yellow']);
    });

    it('keeps the first datasheet of a colour sold in two fits', function (): void {
        $link = pwImportStyle('EST46', ['ORR' => pwPage('EST46', 'ORR'), 'ORS' => pwPage('EST46', 'ORS')]);
        pwAnswerDatasheets();

        $result = app(ProductSheetSync::class)->sync($link);
        $sheets = $link->product->getMedia('documents');

        expect($result->downloaded)->toBe(1)
            ->and($sheets)->toHaveCount(1)
            ->and($sheets->first()->getCustomProperty('colour'))->toBe('Orange')
            ->and($sheets->first()->getCustomProperty('source_url'))->toEndWith('itemcol=EST46ORR');
    });

    it('does not download a sheet it already holds', function (): void {
        $link = pwImportStyle('FW95', ['BKR' => pwPage('FW95', 'BKR')]);
        pwAnswerDatasheets();

        app(ProductSheetSync::class)->sync($link);
        $again = app(ProductSheetSync::class)->sync($link);

        expect($again->downloaded)->toBe(0)->and($again->kept)->toBe(1);
        Http::assertSentCount(1);
    });

    it('keeps a body that is not a PDF out of the product and reports it', function (): void {
        $link = pwImportStyle('FW95', ['BKR' => pwPage('FW95', 'BKR')]);
        Http::fake(['documents.portwest.com/*' => Http::response('<html>Error</html>', 200, ['Content-Type' => 'text/html'])]);

        $result = app(ProductSheetSync::class)->sync($link);

        expect($result->downloaded)->toBe(0)
            ->and($result->failed)->toHaveCount(1)
            ->and($link->product->getMedia('documents'))->toHaveCount(0);
    });

    it('waits 3 seconds between requests to the documents host and the usual gap elsewhere', function (): void {
        expect(config('vendorsync.images.host_throttle_ms'))->toBe(['documents.portwest.com' => 3000])
            ->and(config('vendorsync.images.throttle_ms'))->toBe(250);
    });
});
