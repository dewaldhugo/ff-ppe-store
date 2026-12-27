<?php

declare(strict_types=1);

use App\Domain\Catalogue\Collections\CategoryTree;
use App\Domain\VendorSync\Beeswift\BeeswiftFootwear;
use App\Domain\VendorSync\Beeswift\BeeswiftMapper;
use App\Domain\VendorSync\Beeswift\BeeswiftText;
use App\Domain\VendorSync\Data\MappingResult;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Import\DraftReason;
use App\Domain\VendorSync\Normalisers\PricingRules;

/*
 * The Beeswift mapper (code BS). The rows are synthetic, modelled on the two real files (the product data file and the stock
 * and price list); the real files are never a test fixture.
 */

beforeEach(function (): void {
    config()->set('vendorsync.markup', '1.5');
    config()->set('vendorsync.vendors.BS.markup', null);
});

/**
 * One mapper row: a row of the product data file with its stock and price list row under `Stock`. Defaults describe a pair of
 * black work trousers.
 *
 * @param  array<string, mixed>  $set  Data file columns.
 * @param  array<string, string>|null  $stock  Stock row columns to change, or null for a SKU the stock list does not have.
 * @return array<string, mixed>
 */
function bsRow(array $set = [], ?array $stock = []): array
{
    $row = [
        'Item-no' => 'SFTGRABL46T',
        'Description' => 'STRETCH WORKWEAR GRANADA TROUSER BLACK 46T',
        'Product Group' => 'Poly-Cotton Workwear',
        'Brand' => 'https://www.beeswiftonline.com/Brands/2025_CLICK_Workwear.jpg',
        'Image File' => 'https://www.beeswiftonline.com/Images/SFTGRABL.JPG',
        'Extra Image Files' => 'Extra\\SFTGRABL_1.jpg,Extra\\SFTGRABL_2.jpg',
        'Weight' => '0.728',
        'UOM' => 'Each',
        'UOM Unit' => '1',
        'Price' => '18.1',
        'Price Origin' => 'Item',
        'Tax Rate' => '1',
        'Pack Size' => '1',
        'Sales Text' => '',
        'Barcode' => '5030566440441',
        'Tariff Code' => '62034311',
        'Category' => 'Workwear',
        'Sub Category' => 'Trousers',
        'Country of Origin' => 'PK',
        'Web Group' => 'SFTGRA',
        'Web Group Description' => 'Beeswift Granada Stretch Ripstop Work Trousers',
        'Web Description' => 'BEESWIFT GRANADA STRETCH RIPSTOP WORK TROUSERS BLACK 46T',
        'HTML Sales Text' => '',
        'Colour' => 'Black',
        'Size' => '46T',
        'Discontinuing' => '',
        ...$set,
    ];

    $row['Stock'] = $stock === null ? null : [
        'QTY' => '10',
        'Uom' => '1',
        'Price' => '18.10',
        'PackSize' => '1',
        'Barcode' => (string) $row['Barcode'],
        'VatPercent' => '20.000',
        'Description' => (string) $row['Description'],
        ...$stock,
    ];

    return $row;
}

/**
 * @param  list<array<string, mixed>>  $rows
 */
function mapBs(array $rows, string $id = 'SFTGRA'): MappingResult
{
    return app('vendorsync.mapper.BS')->map(new RawRecord($id, ['rows' => $rows]));
}

function bsHasMessage(MappingResult $result, string $fragment): bool
{
    return collect($result->messages)->contains(fn (string $message): bool => str_contains($message, $fragment));
}

/** A zero rated safety boot row, the shape the real file has for boots. */
function bsBoot(array $set = [], array $stock = []): array
{
    return bsRow([
        'Item-no' => 'JCB806BL06.5',
        'Description' => 'JCB SPARK 2 COMPOSITE MID CUT S3S BLACK 06.5(40)',
        'Web Description' => 'JCB WORKWEAR SPARK 2 COMPOSITE MID CUT SAFETY BOOT BLACK 06.5',
        'Sales Text' => '* EN ISO 20345:2022 S3S SRC CI* Composite toe cap* Slip resistant outsole',
        'Brand' => 'https://www.beeswiftonline.com/Brands/JCB-Workwear.jpg',
        'Category' => 'Footwear',
        'Sub Category' => 'Safety Boots',
        'Web Group' => 'JCB806',
        'Web Group Description' => 'JCB Spark 2 Composite Safety Boot',
        'Tax Rate' => '2',
        'Colour' => 'Black',
        'Size' => '6.5',
        ...$set,
    ], ['VatPercent' => '0.000', ...$stock]);
}

describe('a clothing product', function (): void {
    it('maps one Web Group to one product with a variant per row', function (): void {
        $result = mapBs([
            bsRow(),
            bsRow([
                'Item-no' => 'SFTGRAN44S',
                'Description' => 'STRETCH WORKWEAR GRANADA TROUSER NAVY 44S',
                'Image File' => 'https://www.beeswiftonline.com/Images/SFTGRAN.JPG',
                'Extra Image Files' => 'Extra\\SFTGRAN_1.jpg',
                'Barcode' => '5030566440625',
                'Colour' => 'Navy Blue',
                'Size' => '44S',
            ], ['QTY' => '0']),
        ]);

        $product = $result->product;

        expect($product)->not->toBeNull()
            ->and($product->vendorCode)->toBe('BS')
            ->and($product->vendorProductId)->toBe('SFTGRA')
            ->and($product->name)->toBe('Beeswift Granada Stretch Ripstop Work Trousers')
            ->and($product->brand)->toBe('Click')
            ->and($product->label)->toBe('Click Beeswift Granada Stretch Ripstop Work Trousers [SFTGRA]')
            ->and($product->collections)->toBe(['trousers-shorts'])
            ->and($product->productType)->toBe('workwear')
            ->and($product->countryOfOrigin)->toBe('PK')
            ->and($product->commodityCode)->toBe('62034311')
            ->and($product->gender)->toBe('Unisex')
            ->and($product->draftReasons)->toBe([])
            ->and($product->clearance)->toBeFalse()
            ->and($product->safetyClass)->toBeNull()
            ->and($product->features)->toBe([])
            ->and($product->standards)->toBe([])
            ->and($product->colours())->toBe(['Black' => null, 'Navy Blue' => null])
            ->and($product->variants)->toHaveCount(2);

        $black = $product->variants[0];

        expect($black->sku)->toBe('BS-SFTGRABL46T')
            ->and($black->vendorSku)->toBe('SFTGRABL46T')
            ->and($black->ean)->toBe('5030566440441')
            ->and($black->colour)->toBe('Black')
            ->and($black->shoeSize)->toBe('46T')
            ->and($black->sizeOptionHandle)->toBe('garment_size')
            ->and($black->euSize)->toBeNull()
            // 18.10 x 1.5, in pence.
            ->and($black->costPrice)->toBe(1810)
            ->and($black->price)->toBe(2715)
            ->and($black->comparePrice)->toBeNull()
            ->and($black->vendorStock)->toBe(10)
            ->and($black->sellable)->toBeTrue()
            ->and($black->taxClass)->toBe('standard')
            ->and($black->weightKg)->toBe(0.728)
            ->and($black->lengthMm)->toBeNull()
            ->and($black->vendorProductName)->toBe('STRETCH WORKWEAR GRANADA TROUSER BLACK 46T')
            ->and($black->vendorColour)->toBe('Black')
            ->and($black->vendorSize)->toBe('46T')
            ->and($product->variants[1]->vendorStock)->toBe(0);
    });

    it('lists the main picture of each colour and its extras, once', function (): void {
        $result = mapBs([
            bsRow(['Item-no' => 'A-30', 'Size' => '30']),
            bsRow(['Item-no' => 'A-32', 'Size' => '32']),
            bsRow(['Item-no' => 'B-30', 'Colour' => 'Navy Blue', 'Size' => '30', 'Image File' => 'https://www.beeswiftonline.com/Images/SFTGRAN.JPG', 'Extra Image Files' => 'Extra\\SFTGRAN_1.jpg']),
        ]);

        $urls = collect($result->product->images)->map(fn ($image): string => $image->colour.' '.$image->role.' '.$image->url)->all();

        expect($urls)->toBe([
            'Black main https://www.beeswiftonline.com/Images/SFTGRABL.JPG',
            'Black detail https://www.beeswiftonline.com/Images/Extra/SFTGRABL_1.jpg',
            'Black detail https://www.beeswiftonline.com/Images/Extra/SFTGRABL_2.jpg',
            'Navy Blue main https://www.beeswiftonline.com/Images/SFTGRAN.JPG',
            'Navy Blue detail https://www.beeswiftonline.com/Images/Extra/SFTGRAN_1.jpg',
        ]);
    });

    it('ignores a bare folder URL and a blank image', function (): void {
        $result = mapBs([bsRow(['Image File' => 'https://www.beeswiftonline.com/Images/', 'Extra Image Files' => ''])]);

        expect($result->product->images)->toBe([]);
    });

    it('uses the stock and price list for price and stock, and the data file when the list lacks the SKU', function (): void {
        $listed = mapBs([bsRow(['Price' => '18.1'], ['Price' => '20.00', 'QTY' => '7'])])->product->variants[0];
        $unlisted = mapBs([bsRow(['Price' => '18.1'], null)])->product->variants[0];

        expect($listed->costPrice)->toBe(2000)
            ->and($listed->price)->toBe(3000)
            ->and($listed->vendorStock)->toBe(7)
            ->and($unlisted->costPrice)->toBe(1810)
            ->and($unlisted->vendorStock)->toBe(0)
            ->and($unlisted->ean)->toBe('5030566440441')
            ->and($unlisted->taxClass)->toBe('standard');
    });

    it('applies the vendor markup override', function (): void {
        config()->set('vendorsync.vendors.BS.markup', '2');

        expect(mapBs([bsRow()])->product->variants[0]->price)->toBe(3620);
    });

    it('does not import a SKU with no cost', function (): void {
        $result = mapBs([bsRow(['Item-no' => 'A'], ['Price' => '0.00']), bsRow(['Item-no' => 'B'])]);

        expect($result->product->variants)->toHaveCount(1)
            ->and(bsHasMessage($result, '1 SKU with no cost'))->toBeTrue();
    });

    it('turns a size the vendor spells long into the short form', function (string $raw, string $expected): void {
        $variant = mapBs([bsRow(['Size' => $raw])])->product->variants[0];

        expect($variant->shoeSize)->toBe($expected);
    })->with([
        ['XXXL', '3XL'],
        ['XXXXL', '4XL'],
        ['2ZL', 'XXL'],
        ['LGE', 'L'],
        ['MED', 'M'],
        ['38T', '38T'],
        ['10', '10'],
    ]);

    it('gives a product with no colour and no size the neutral values', function (): void {
        $variant = mapBs([bsRow(['Colour' => '', 'Size' => ''])])->product->variants[0];

        expect($variant->colour)->toBe('Standard')
            ->and($variant->shoeSize)->toBe('One Size')
            ->and($variant->vendorSize)->toBeNull();
    });

    it('keeps one of two rows with the same colour and size, the one with a barcode', function (): void {
        $result = mapBs([
            bsRow(['Item-no' => 'A', 'Barcode' => ''], ['Barcode' => '']),
            bsRow(['Item-no' => 'B', 'Barcode' => '5030566440999']),
        ]);

        expect($result->product->variants)->toHaveCount(1)
            ->and($result->product->variants[0]->vendorSku)->toBe('B')
            ->and(bsHasMessage($result, 'repeating a colour and size'))->toBeTrue();
    });

    it('stores a barcode of 8 to 14 digits only', function (string $barcode, ?string $expected): void {
        $variant = mapBs([bsRow(['Barcode' => ''], ['Barcode' => $barcode])])->product->variants[0];

        expect($variant->ean)->toBe($expected);
    })->with([
        ['5030566440441', '5030566440441'],
        ['00800239011385', '00800239011385'],
        ['', null],
        ['123', null],
        ['12345678901234567890', null],
    ]);

    it('puts the vendor wording of the size and colour on the offer', function (): void {
        $variant = mapBs([bsRow(['Colour' => 'SATURN YELLOW / NAVY', 'Size' => 'XXXL'])])->product->variants[0];

        expect($variant->colour)->toBe('Saturn Yellow / Navy')
            ->and($variant->vendorColour)->toBe('SATURN YELLOW / NAVY')
            ->and($variant->vendorSize)->toBe('XXXL');
    });

    it('reads the gender from the name', function (string $description, string $expected): void {
        expect(mapBs([bsRow(['Web Group Description' => $description])])->product->gender)->toBe($expected);
    })->with([
        ['Click Womens Polo Shirt', 'Women'],
        ['Ladies Hi-Vis Waistcoat', 'Women'],
        ['JCB Mens Stretch Trousers', 'Men'],
        ['JCB Unisex Fleece', 'Unisex'],
        ['Beeswift Heavyweight Boilersuit', 'Unisex'],
    ]);
});

describe('a footwear product', function (): void {
    it('reads the sizes, safety class, features, standard, toecap and cut from the wording', function (): void {
        $result = mapBs([bsBoot()], 'JCB806');
        $product = $result->product;
        $variant = $product->variants[0];

        expect($product->collections)->toBe(['safety-boots'])
            ->and($product->productType)->toBe('safety-footwear')
            ->and($product->brand)->toBe('JCB')
            ->and($product->safetyClass)->toBe('S3S')
            ->and($product->features)->toBe(['SRC', 'CI'])
            ->and($product->standards)->toBe(['EN ISO 20345:2022'])
            ->and($product->toecap)->toBe('Composite')
            ->and($product->cut)->toBe('Mid')
            ->and($variant->sizeOptionHandle)->toBe('shoe_size')
            ->and($variant->shoeSize)->toBe('6.5')
            ->and($variant->euSize)->toBe('40')
            ->and($variant->taxClass)->toBe('zero-protective')
            ->and($variant->price)->toBe(2715);
    });

    it('leaves the safety fields empty when the wording does not state them', function (): void {
        $result = mapBs([bsBoot([
            'Description' => 'JCB LOADALL HONEY BOOT SIZE 04',
            'Web Description' => 'JCB WORKWEAR LOADALL BOOTS HONEY 04',
            'Sales Text' => '* Leather upper* Padded collar',
            'Size' => '4',
        ])], 'JCB806');

        expect($result->product->safetyClass)->toBeNull()
            ->and($result->product->features)->toBe([])
            ->and($result->product->standards)->toBe([])
            ->and($result->product->toecap)->toBeNull()
            ->and($result->product->cut)->toBeNull()
            ->and($result->product->variants[0]->euSize)->toBeNull();
    });

    it('files safety wellingtons by their wording and plain ones as wellingtons', function (): void {
        $safety = mapBs([bsBoot([
            'Sub Category' => 'Wellingtons',
            'Description' => 'DUNLOP ASTON SAFETY BLACK WELLINGTON 10',
            'Web Description' => 'DUNLOP BEESWIFT ASTON FULL SAFETY WELLINGTONS BLACK 10',
            'Sales Text' => '',
            'Size' => '10',
        ])]);
        $plain = mapBs([bsBoot([
            'Sub Category' => 'Wellingtons',
            'Description' => 'WORK-IT PVC WELLINGTON GREEN 10',
            'Web Description' => 'WORK-IT PVC WELLINGTONS GREEN 10',
            'Sales Text' => '',
            'Tax Rate' => '1',
            'Size' => '10',
        ], ['VatPercent' => '20.000'])]);

        expect($safety->product->collections)->toBe(['safety-wellingtons'])
            ->and($safety->product->safetyClass)->toBeNull()
            ->and($plain->product->collections)->toBe(['wellingtons'])
            ->and($plain->product->safetyClass)->toBeNull()
            ->and($plain->product->variants[0]->taxClass)->toBe('standard');
    });

    it('reports a shoe size it cannot read and drafts the product when none is left', function (): void {
        $result = mapBs([bsBoot(['Size' => '']), bsBoot(['Item-no' => 'JCB806BL07', 'Size' => 'N/A'])], 'JCB806');

        expect($result->product->variants)->toBe([])
            ->and($result->product->draftReasons)->toBe([DraftReason::UNKNOWN_SIZE])
            ->and($result->facts)->toContain(['unknown_size', '(blank)'])
            ->and(bsHasMessage($result, 'size that is not in the size chart'))->toBeTrue();
    });

    it('takes the EU size from a size cell that carries both', function (): void {
        $variant = mapBs([bsBoot(['Size' => '41/07'])])->product->variants[0];

        expect($variant->shoeSize)->toBe('7')
            ->and($variant->euSize)->toBe('41');
    });

    it('rates a boot, wellington or helmet at 0% as zero-protective without a report', function (): void {
        $result = mapBs([bsBoot()]);

        expect($result->product->variants[0]->taxClass)->toBe('zero-protective')
            ->and(bsHasMessage($result, 'zero rated'))->toBeFalse();
    });

    it('keeps a shoe or trainer at 0% zero-protective and reports it', function (): void {
        $result = mapBs([bsBoot(['Sub Category' => 'Safety Trainers'])]);

        expect($result->product->collections)->toBe(['safety-trainers'])
            ->and($result->product->variants[0]->taxClass)->toBe('zero-protective')
            ->and(bsHasMessage($result, 'zero rated but not a boot, wellington or helmet'))->toBeTrue();
    });

    it('files slippers nowhere, because that category is retired, and drafts the product', function (): void {
        $result = mapBs([bsBoot(['Sub Category' => 'Safety Slippers', 'Tax Rate' => '1'], ['VatPercent' => '20.000'])]);

        expect($result->product->collections)->toBe([])
            ->and($result->product->productType)->toBe('accessories')
            ->and($result->product->draftReasons)->toContain(DraftReason::UNMAPPED_CATEGORY)
            ->and(bsHasMessage($result, 'is not mapped to a collection'))->toBeTrue();
    });

    it('sizes socks as garments and reports a size Excel turned into a date', function (): void {
        $result = mapBs([bsRow([
            'Item-no' => 'JCBX000044Y',
            'Description' => 'JCB WORK SOCKS WITH ADDED ELASTANE BLACK 6-11',
            'Category' => 'Footwear',
            'Sub Category' => 'Socks',
            'Size' => '46332',
        ])]);

        $variant = $result->product->variants[0];

        expect($result->product->collections)->toBe(['socks'])
            ->and($variant->sizeOptionHandle)->toBe('garment_size')
            ->and($variant->shoeSize)->toBe('6-11')
            ->and(bsHasMessage($result, 'damaged in the Excel file'))->toBeTrue();
    });
});

describe('VAT', function (): void {
    it('reads the rate from the stock list first and the data file code second', function (): void {
        $fromList = mapBs([bsRow(['Tax Rate' => '1', 'Category' => 'Head & Face', 'Sub Category' => 'Head Protection'], ['VatPercent' => '0.000'])])->product->variants[0];
        $fromCode = mapBs([bsRow(['Tax Rate' => '2', 'Category' => 'Head & Face', 'Sub Category' => 'Head Protection'], null)])->product->variants[0];
        $standard = mapBs([bsRow(['Tax Rate' => '1'], null)])->product->variants[0];

        // Helmets are the other zero-protective product.
        expect($fromList->taxClass)->toBe('zero-protective')
            ->and($fromCode->taxClass)->toBe('zero-protective')
            ->and($standard->taxClass)->toBe('standard');
    });

    it('is 20 percent when neither file states a rate', function (): void {
        $helmet = ['Category' => 'Head & Face', 'Sub Category' => 'Head Protection'];
        $blank = mapBs([bsRow(['Tax Rate' => '', ...$helmet], ['VatPercent' => ''])]);
        $noStockRow = mapBs([bsRow(['Tax Rate' => '', ...$helmet], null)]);

        expect($blank->product->variants[0]->taxClass)->toBe('standard')
            ->and($noStockRow->product->variants[0]->taxClass)->toBe('standard')
            ->and(bsHasMessage($blank, 'VAT rate that is not 0 or 20%'))->toBeFalse();
    });

    it('does not import a SKU with an unknown tax code', function (): void {
        $result = mapBs([bsRow(['Item-no' => 'A', 'Tax Rate' => '3'], null), bsRow(['Item-no' => 'B'])]);

        expect($result->product->variants)->toHaveCount(1)
            ->and(bsHasMessage($result, 'VAT rate that is not 0 or 20%'))->toBeTrue();
    });

    it('prices a 0% line outside footwear and helmets as standard rate and reports it', function (): void {
        $result = mapBs([bsRow([], ['VatPercent' => '0.000'])]);

        expect($result->product->variants[0]->taxClass)->toBe('standard')
            ->and(bsHasMessage($result, 'zero rated outside footwear and helmets'))->toBeTrue();
    });

    it('does not import a SKU whose rate is neither 0 nor 20 percent', function (): void {
        $result = mapBs([bsRow(['Item-no' => 'A'], ['VatPercent' => '5.000']), bsRow(['Item-no' => 'B'])]);

        expect($result->product->variants)->toHaveCount(1)
            ->and(bsHasMessage($result, 'VAT rate that is not 0 or 20%'))->toBeTrue();
    });
});

describe('packs and items not on the web', function (): void {
    it('skips a pack or box and reports it', function (string $column, string $value): void {
        $row = $column === 'stock'
            ? bsRow(['Item-no' => 'A'], ['Uom' => $value])
            : bsRow(['Item-no' => 'A', $column => $value]);
        $result = mapBs([$row, bsRow(['Item-no' => 'B'])]);

        expect($result->product->variants)->toHaveCount(1)
            ->and($result->product->variants[0]->vendorSku)->toBe('B')
            ->and(bsHasMessage($result, 'sold as a pack or box'))->toBeTrue();
    })->with([
        'unit of measure' => ['UOM Unit', '10'],
        'pack size' => ['Pack Size', '25'],
        'stock list unit' => ['stock', '12'],
    ]);

    it('has no product when every row is a pack', function (): void {
        $result = mapBs([bsRow(['UOM Unit' => '10']), bsRow(['Item-no' => 'B', 'Pack Size' => '50'])]);

        expect($result->product)->toBeNull()
            ->and($result->outOfScope)->toBe('pack_sizes_only');
    });

    it('has no product for an item the vendor does not list on the web', function (): void {
        $result = mapBs([bsRow(['Web Group' => '', 'Category' => '', 'Sub Category' => '', 'Colour' => '', 'Size' => ''])]);

        expect($result->product)->toBeNull()
            ->and($result->outOfScope)->toBe('not_on_web');
    });

    it('reports a record with no rows as an error', function (): void {
        expect(mapBs([])->error)->toContain('has no rows');
    });
});

describe('discontinued lines', function (): void {
    it('keeps selling a discontinued variant while there is stock', function (): void {
        $result = mapBs([bsRow(['Discontinuing' => 'Yes'], ['QTY' => '5'])]);

        expect($result->product->draftReasons)->toBe([])
            ->and($result->product->variants[0]->vendorStock)->toBe(5)
            ->and($result->product->variants[0]->sellable)->toBeTrue();
    });

    it('drafts the product once every variant is discontinued and out of stock', function (): void {
        $result = mapBs([
            bsRow(['Item-no' => 'A', 'Discontinuing' => 'Yes'], ['QTY' => '0']),
            bsRow(['Item-no' => 'B', 'Size' => '48T', 'Discontinuing' => 'Yes'], ['QTY' => '0']),
        ]);

        expect($result->product->draftReasons)->toBe([DraftReason::VENDOR_DISCONTINUED]);
    });

    it('does not draft it while one variant is still current', function (): void {
        $result = mapBs([
            bsRow(['Item-no' => 'A', 'Discontinuing' => 'Yes'], ['QTY' => '0']),
            bsRow(['Item-no' => 'B', 'Size' => '48T'], ['QTY' => '0']),
        ]);

        expect($result->product->draftReasons)->toBe([]);
    });
});

describe('text', function (): void {
    it('makes the key points from the bullets and keeps no description when there is no prose', function (): void {
        $result = mapBs([bsRow(['HTML Sales Text' => '&#149 Stretch fabric for a good fit&#149 Two back pockets&#149THESE ARE LOUD'])]);

        expect($result->product->keyPoints)->toBe(['Stretch fabric for a good fit', 'Two back pockets', 'THESE ARE LOUD'])
            ->and($result->product->description)->toBeNull();
    });

    it('uses the plain sales text bullets when the HTML text has none', function (): void {
        $result = mapBs([bsRow(['Sales Text' => '* 200 Joule steel toe cap* Shock absorber heel* Anti-Static'])]);

        expect($result->product->keyPoints)->toBe(['200 Joule steel toe cap', 'Shock absorber heel', 'Anti-Static']);
    });

    it('uses the prose before the first bullet as the description', function (): void {
        $result = mapBs([bsRow(['HTML Sales Text' => 'Ultra-light safety shoes with a soft upper.&#149 Anti-static&#149 Slip resistant'])]);

        expect($result->product->description)->toBe('Ultra-light safety shoes with a soft upper.')
            ->and($result->product->keyPoints)->toBe(['Anti-static', 'Slip resistant']);
    });

    it('decodes entities and keeps the real characters', function (): void {
        $result = mapBs([bsRow(['HTML Sales Text' => '&#149 Women&rsquo;s fit &amp; cut&#149 Washable to 40°C&#149 Airtoe® toecap'])]);

        expect($result->product->keyPoints)->toBe(['Women’s fit & cut', 'Washable to 40°C', 'Airtoe® toecap']);
    });

    it('keeps ten key points and folds the rest into the description', function (): void {
        $bullets = collect(range(1, 12))->map(fn (int $number): string => "Point {$number}")->implode('* ');
        $result = mapBs([bsRow(['Sales Text' => '* '.$bullets])]);

        expect($result->product->keyPoints)->toHaveCount(10)
            ->and($result->product->keyPoints[9])->toBe('Point 10')
            ->and($result->product->description)->toBe("Point 11\n\nPoint 12");
    });

    it('makes a name in capitals title case and keeps the acronyms', function (): void {
        expect(BeeswiftText::name('  ANSELL LOW VOLTAGE   GLOVES (CLASS 0) 14"  '))->toBe('Ansell Low Voltage Gloves (Class 0) 14"')
            ->and(BeeswiftText::name('PVC SAFETY BOOT S3', ['PVC']))->toBe('PVC Safety Boot S3')
            ->and(BeeswiftText::name('B-SEEN HIVIS VEST'))->toBe('B-Seen Hivis Vest')
            ->and(BeeswiftText::name('Beeswift Granada Trousers'))->toBe('Beeswift Granada Trousers')
            ->and(BeeswiftText::name(null))->toBe('')
            ->and(BeeswiftText::name('CLICK MEDICAL TRAUMA DRESSING 10 x 18 - MEDIUM'))->toBe('Click Medical Trauma Dressing 10 x 18 - Medium')
            ->and(BeeswiftText::name('Click Medical Large First Aid Kit'))->toBe('Click Medical Large First Aid Kit');
    });

    it('takes the brand off the front of a name, so the slug does not say it twice', function (?string $brand, string $name, string $expected): void {
        expect(BeeswiftText::withoutBrand($name, $brand))->toBe($expected);
    })->with([
        ['Click Medical', 'Click Medical Large First Aid Kit', 'Large First Aid Kit'],
        ['click medical', 'CLICK MEDICAL Trauma Dressing', 'Trauma Dressing'],
        ['B-Seen', 'B-Seen Hi-Vis Vest', 'Hi-Vis Vest'],
        ['3M', '3M 9320+ Aura FFP2', '9320+ Aura FFP2'],
        ['Bollé', 'Bolle Seamless Prescription Eyewear Voucher', 'Seamless Prescription Eyewear Voucher'],
        ['Click', 'Clicker Gloves', 'Clicker Gloves'],
        ['Click', 'Click', 'Click'],
        ['Click', 'Beeswift Granada Trousers', 'Beeswift Granada Trousers'],
        [null, 'Click Medical Large First Aid Kit', 'Click Medical Large First Aid Kit'],
    ]);

    it('maps a product whose name starts with its brand without the brand in the name', function (): void {
        $product = mapBs([bsRow(['Brand' => 'https://www.beeswiftonline.com/Brands/ClickMedical.jpg', 'Web Group Description' => 'Click Medical Large First Aid Kit'])])->product;

        expect($product->brand)->toBe('Click Medical')
            ->and($product->name)->toBe('Large First Aid Kit')
            ->and($product->label)->toBe('Click Medical Large First Aid Kit [SFTGRA]');
    });

    it('falls back to the other descriptions for the name', function (): void {
        $product = mapBs([bsRow(['Web Group Description' => '', 'Web Description' => 'BEESWIFT GRANADA TROUSERS BLACK 46T'])])->product;

        expect($product->name)->toBe('Beeswift Granada Trousers Black 46T');
    });
});

describe('brands', function (): void {
    it('names the brand from the logo file, whatever its case or extension', function (string $url, ?string $brand): void {
        $result = mapBs([bsRow(['Brand' => $url])]);

        expect($result->product->brand)->toBe($brand)
            ->and(collect($result->facts)->contains(fn (array $fact): bool => $fact[0] === 'unmapped_brand'))->toBeFalse();
    })->with([
        ['https://www.beeswiftonline.com/Brands/Dunlop.JPG', 'Dunlop'],
        ['https://www.beeswiftonline.com/Brands/dunlop.jpg', 'Dunlop'],
        ['https://www.beeswiftonline.com/Brands/2025_BSEEN.jpg', 'B-Seen'],
        ['https://www.beeswiftonline.com/Brands/2025_CLICK_Footwear.jpg', 'Click'],
        ['https://www.beeswiftonline.com/Brands/ClickMedical.jpg', 'Click Medical'],
        ['https://www.beeswiftonline.com/Brands/blank.JPG', null],
        ['', null],
    ]);

    it('has no brand for a logo it does not know, and reports it', function (): void {
        $result = mapBs([bsRow(['Brand' => 'https://www.beeswiftonline.com/Brands/Mystery.jpg'])]);

        expect($result->product->brand)->toBeNull()
            ->and($result->facts)->toContain(['unmapped_brand', 'mystery']);
    });

    it('takes the logo most of the group points at', function (): void {
        $result = mapBs([
            bsRow(['Item-no' => 'A', 'Brand' => 'https://www.beeswiftonline.com/Brands/Flex.jpg']),
            bsRow(['Item-no' => 'B', 'Size' => '48T', 'Brand' => 'https://www.beeswiftonline.com/Brands/2025_CLICK_Workwear.jpg']),
            bsRow(['Item-no' => 'C', 'Size' => '50T', 'Brand' => 'https://www.beeswiftonline.com/Brands/2025_CLICK_Workwear.jpg']),
        ]);

        expect($result->product->brand)->toBe('Click');
    });
});

describe('categories', function (): void {
    it('files each category and sub category in a leaf of the contract tree', function (string $category, string $sub, string $leaf): void {
        $result = mapBs([bsRow(['Category' => $category, 'Sub Category' => $sub, 'Tax Rate' => '1'])]);

        expect($result->product->collections)->toBe([$leaf])
            ->and($result->product->draftReasons)->not->toContain(DraftReason::UNMAPPED_CATEGORY);
    })->with([
        ['Workwear', 'Trousers', 'trousers-shorts'],
        ['Workwear', 'Thermals', 'base-layers'],
        ['Workwear', 'Hats', 'hats-beanies-scarves'],
        ['High Visibility', 'Waistcoats / Vests', 'high-visibility'],
        ['High Visibility', 'Coveralls / Boilersuits', 'high-visibility'],
        ['Weather Proof', 'Bib & Braces', 'waterproof-weather-protection'],
        ['Weather Proof', 'Jackets', 'waterproof-weather-protection'],
        ['ARC Flash', 'Polo Shirts', 'flame-retardant-arc-flash'],
        ['ARC Flash', 'Harnesses & Lanyards', 'fall-protection'],
        ['Fire Retardant', 'Jerkins', 'flame-retardant-arc-flash'],
        ['Gloves', 'Nitrile', 'gloves'],
        ['Head & Face', 'Respiratory Protection', 'respiratory-protection'],
        ['Head & Face', 'Hearing Protection', 'hearing-protection'],
        ['Head & Face', 'Eyewear Cleaning', 'other-ppe'],
        ['Fall Arrest', 'Harnesses', 'fall-protection'],
        ['Disposable', 'Footwear', 'overshoes'],
        ['Retail Packaged', 'Respirtory Protection', 'respiratory-protection'],
        ['Medical Devices', 'First Aid Kits', 'first-aid-medical'],
        ['Retail Packaged', 'Medical Devices', 'first-aid-medical'],
        ['Skin Care', 'Dispensers', 'hygiene-skin-care-spill-control'],
        ['Spill Control', 'Kits', 'hygiene-skin-care-spill-control'],
        ['Janitorial', 'Towels', 'hygiene-skin-care-spill-control'],
        ['Knives', 'Cutters', 'knives-cutting-tools'],
        ['Retail Packaged', 'Safety knives', 'knives-cutting-tools'],
        ['Safety Signs', 'Posters', 'safety-signs'],
        ['Accessories', 'Torches / Lamps', 'other-accessories'],
        ['Accessories', 'Holdalls / Bags', 'bags-wallets'],
        ['Accessories', 'Back Supports', 'other-ppe'],
    ]);

    it('drafts a product in a category or sub category it does not know', function (string $category, string $sub): void {
        $result = mapBs([bsRow(['Category' => $category, 'Sub Category' => $sub])]);

        expect($result->product->collections)->toBe([])
            ->and($result->product->draftReasons)->toContain(DraftReason::UNMAPPED_CATEGORY);
    })->with([
        ['Brand New Category', 'Anything'],
        ['Workwear', 'Something New'],
        ['Footwear', 'Something New'],
    ]);

    it('sends every mapped handle to a real leaf of the category tree', function (): void {
        $leaves = CategoryTree::leaves();
        $missing = [];

        foreach (config('vendorsync.beeswift.categories') as $category => $subs) {
            foreach ($subs as $sub => $target) {
                foreach ((array) $target as $handle) {
                    if (! in_array($handle, $leaves, true)) {
                        $missing[] = "{$category} / {$sub} => {$handle}";
                    }
                }
            }
        }

        expect($missing)->toBe([]);
    });

    it('never files anything under a retired category', function (): void {
        $handles = collect(config('vendorsync.beeswift.categories'))->flatten()->filter()->unique()->all();

        expect(array_intersect($handles, CategoryTree::RETIRED))->toBe([]);
    });
});

describe('footwear wording', function (): void {
    it('reads the EU size from the descriptions the vendor writes', function (string $description, string $uk, ?string $eu): void {
        expect(BeeswiftFootwear::euSize($description, $uk))->toBe($eu);
    })->with([
        ['JCB SPARK 2 COMPOSITE MID CUT S3S BLACK 06.5(40)', '6.5', '40'],
        ['STEPLITE X SOLID GRIP F/S S5 NON METALLIC BLACK 05(38)', '5', '38'],
        ['D/D SHOE BLACK 44/10', '10', '44'],
        ['PUROFORT TERRAPRO FULL SAFETY YELLOW WELLINGTON SIZE 06/39', '6', '39'],
        ['MANAGERS SHOE BLK S1 SZ 6.5/40', '6.5', '40'],
        ['UVEX 1 X-TENDED SUPPORT S1 SRC SHOE SZ 10.5 (45)', '10.5', '45'],
        ['LAVORO EXPLORATION HIGH BOOT SIZE 11 EU46', '11', '46'],
        ['JCB LOADALL HONEY BOOT SIZE 04', '4', null],
        ['TROUSER SIZE (12)', '12', null],
        ['SOMETHING 30/32', '30', null],
    ]);

    it('reads a UK size cell', function (string $cell, ?string $uk, ?string $eu): void {
        expect(BeeswiftFootwear::ukSize($cell))->toBe([$uk, $eu]);
    })->with([
        ['6.5', '6.5', null],
        ['10.0', '10', null],
        ['41/07', '7', '41'],
        ['07/41', '7', '41'],
        ['46332', null, null],
        ['XL', null, null],
        ['', null, null],
    ]);

    it('reads the class, the features and the standards', function (): void {
        $text = BeeswiftFootwear::text([
            'Description' => 'JCB CAGELOW 2 COMPOSITE TRAINER S1 PS BLACK 09(43)',
            'Sales Text' => '* HI-VIS tongue* ESD* SRC* Waterproof upper* Non metallic* EN ISO 20345 and EN ISO 20347:2022',
        ]);

        expect(BeeswiftFootwear::safetyClass($text))->toBe('S1PS')
            // HI-VIS is not the HI feature.
            ->and(BeeswiftFootwear::features($text))->toBe(['ESD', 'SRC', 'WR', 'METAL_FREE'])
            ->and(BeeswiftFootwear::standards($text))->toBe(['EN ISO 20345', 'EN ISO 20347:2022']);
    });

    it('does not read a class out of another word', function (): void {
        $text = BeeswiftFootwear::text(['Description' => 'SUPER CLICK SAFETY BOOT BLACK', 'Sales Text' => '* Oil resistant']);

        expect(BeeswiftFootwear::safetyClass($text))->toBeNull()
            ->and(BeeswiftFootwear::features($text))->toBe([]);
    });
});

describe('configuration', function (): void {
    it('resolves the mapper for vendor code BS', function (): void {
        expect(app('vendorsync.mapper.BS'))->toBeInstanceOf(BeeswiftMapper::class)
            ->and(config('vendorsync.vendors.BS.name'))->toBe('Beeswift')
            ->and(config('vendorsync.vendors.BS.stock_buffer'))->toBe(1)
            ->and(config('vendorsync.vendors.BS.stock_authority'))->toBe('catalogue')
            ->and(PricingRules::markup('BS'))->toBe('1.5');
    });

    it('refuses a markup outside 1 to 5', function (): void {
        config()->set('vendorsync.vendors.BS.markup', '9');

        expect(fn () => app('vendorsync.mapper.BS'))->toThrow(InvalidArgumentException::class);
    });
});
