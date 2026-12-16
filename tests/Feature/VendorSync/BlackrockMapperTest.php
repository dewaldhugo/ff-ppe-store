<?php

declare(strict_types=1);

use App\Domain\Catalogue\Collections\CategoryTree;
use App\Domain\VendorSync\Blackrock\BlackrockMapper;
use App\Domain\VendorSync\Blackrock\BlackrockPage;
use App\Domain\VendorSync\Data\MappingResult;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Import\DraftReason;
use Tests\Support\VendorSync;

/*
 * The Blackrock mapper (code BR). The rows are synthetic, in the shape BlackrockSource gives (BlackrockColumns); the real files are
 * never a test fixture.
 */

beforeEach(function (): void {
    config()->set('vendorsync.markup', '1.5');
    config()->set('vendorsync.vendors.BR.markup', null);
});

/**
 * One source row of a trainer in UK size 8. Defaults are overridden by name.
 *
 * @param  array<string, mixed>  $set
 * @return array<string, mixed>
 */
function brmRow(array $set = []): array
{
    return array_replace([
        'item' => 'CF1008',
        'description' => 'Carson Composite Trainer - Size 08 (Euro 42)',
        'barcode' => '5019200283781',
        'multiple' => '1',
        'price' => '23.05',
        'section' => 'Safety Trainers',
        'colour' => null,
        'leg' => null,
        'size' => '08 (Euro 42)',
        'uk' => '08',
        'eu' => '42',
        'unparsed' => [],
        'stock' => ['qty' => '1222', 'due' => '', 'category' => 'Footwear', 'barcode' => '5019200283781', 'description' => 'Carson Composite Trainer'],
    ], $set);
}

/**
 * @param  list<array<string, mixed>>  $rows
 * @param  array<string, mixed>  $set  Payload keys to change.
 */
function brmMap(array $rows, array $set = []): MappingResult
{
    $section = (string) ($rows[0]['section'] ?? 'Safety Trainers');
    $payload = array_replace(['stem' => 'Carson Composite Trainer', 'packaging' => null, 'sharedName' => false, 'sections' => [$section], 'rows' => $rows], $set);

    return app('vendorsync.mapper.BR')->map(new RawRecord('carson-composite-trainer', $payload));
}

describe('a footwear product', function (): void {
    it('is mapped to the shoe scale with the UK size, the EU size, the cost times 1.5 and the stock', function (): void {
        $result = brmMap([brmRow(), brmRow(['item' => 'CF1009', 'size' => '09 (Euro 43)', 'uk' => '09', 'eu' => '43', 'stock' => null])]);
        $product = $result->product;

        expect(app('vendorsync.mapper.BR'))->toBeInstanceOf(BlackrockMapper::class)
            ->and($product->vendorCode)->toBe('BR')
            ->and($product->brand)->toBe('Blackrock')
            ->and($product->name)->toBe('Carson Composite Trainer')
            ->and($product->productType)->toBe('safety-footwear')
            ->and($product->collections)->toBe(['safety-trainers'])
            ->and($product->draftReasons)->toBe([])
            ->and($product->variants)->toHaveCount(2);

        $eight = $product->variants[0];

        expect($eight->sku)->toBe('BR-CF1008')
            ->and($eight->vendorSku)->toBe('CF1008')
            ->and($eight->shoeSize)->toBe('8')
            ->and($eight->euSize)->toBe('42')
            ->and($eight->sizeOptionHandle)->toBe('shoe_size')
            ->and($eight->colour)->toBe('Standard')
            ->and($eight->costPrice)->toBe(2305)
            ->and($eight->price)->toBe(3458)
            ->and($eight->comparePrice)->toBeNull()
            ->and($eight->taxClass)->toBe('standard')
            ->and($eight->vendorStock)->toBe(1222)
            ->and($eight->ean)->toBe('5019200283781')
            ->and($product->variants[1]->vendorStock)->toBe(0);
    });

    it('reads a half size', function (): void {
        $variant = brmMap([brmRow(['size' => '06.5 (Euro 40)', 'uk' => '06.5', 'eu' => '40'])])->product->variants[0];

        expect($variant->shoeSize)->toBe('6.5')->and($variant->euSize)->toBe('40');
    });

    it('takes the UK size from the EU size when the row gives only that', function (): void {
        $variant = brmMap([brmRow(['uk' => null, 'eu' => '42'])])->product->variants[0];

        expect($variant->shoeSize)->toBe('8');
    });

    it('does not import a pair with no size it can read, and drafts a product left with none', function (): void {
        $result = brmMap([brmRow(['size' => null, 'uk' => null, 'eu' => null])]);

        expect($result->product->variants)->toBe([])
            ->and($result->product->draftReasons)->toBe([DraftReason::UNKNOWN_SIZE])
            ->and(implode(' ', $result->messages))->toContain('not in the size chart');
    });

    it('keeps the first of two rows that share a colour and size and reports the other', function (): void {
        $result = brmMap([brmRow(['item' => '5400808']), brmRow(['item' => '5400809'])]);

        expect($result->product->variants)->toHaveCount(1)
            ->and($result->product->variants[0]->vendorSku)->toBe('5400808')
            ->and(implode(' ', $result->messages))->toContain('5400809')->toContain('repeating a colour and size');
    });
});

describe('a garment product', function (): void {
    it('keeps the colour of the description, written with capitals, and the garment sizes', function (): void {
        $rows = [
            brmRow(['item' => '8030004', 'section' => 'Waistcoats/Vests', 'colour' => 'Yellow', 'size' => 'M', 'uk' => null, 'eu' => null]),
            brmRow(['item' => '8030007', 'section' => 'Waistcoats/Vests', 'colour' => 'orange/black', 'size' => '2XL', 'uk' => null, 'eu' => null]),
        ];
        $product = brmMap($rows, ['stem' => 'Hi-Vis Waistcoat'])->product;

        expect($product->collections)->toBe(['high-visibility'])
            ->and($product->productType)->toBe('workwear')
            ->and($product->variants[0]->colour)->toBe('Yellow')
            ->and($product->variants[0]->shoeSize)->toBe('M')
            ->and($product->variants[0]->sizeOptionHandle)->toBe('garment_size')
            ->and($product->variants[1]->colour)->toBe('Orange/Black')
            ->and($product->variants[1]->shoeSize)->toBe('XXL');
    });

    it('writes a glove size without its leading zero and keeps a child age range as given', function (): void {
        $gloves = brmMap([brmRow(['section' => 'Latex Grip Gloves', 'size' => '08', 'uk' => null, 'eu' => null])], ['stem' => 'Latex Gripper Glove'])->product;
        $child = brmMap([brmRow(['section' => 'Waistcoats/Vests', 'size' => '4-6 years', 'uk' => null, 'eu' => null])], ['stem' => 'Child Hi-Vis Waistcoat'])->product;

        expect($gloves->variants[0]->shoeSize)->toBe('8')
            ->and($gloves->productType)->toBe('gloves')
            ->and($child->variants[0]->shoeSize)->toBe('4-6 years');
    });

    it('is One Size when the row has no size', function (): void {
        $variant = brmMap([brmRow(['section' => 'Ear Protection', 'size' => null, 'uk' => null, 'eu' => null])], ['stem' => 'Basic Ear Defender'])->product->variants[0];

        expect($variant->shoeSize)->toBe('One Size');
    });

    it('joins the leg length to the waist of a trouser and sorts by waist then leg', function (): void {
        $rows = [
            brmRow(['item' => 'T1', 'section' => 'Trousers & Shorts', 'colour' => 'Black/Grey', 'leg' => 'Long', 'size' => '32', 'uk' => null, 'eu' => null]),
            brmRow(['item' => 'T2', 'section' => 'Trousers & Shorts', 'colour' => 'Black/Grey', 'leg' => 'Short', 'size' => '32', 'uk' => null, 'eu' => null]),
            brmRow(['item' => 'T3', 'section' => 'Trousers & Shorts', 'colour' => 'Black/Grey', 'leg' => 'Regular', 'size' => '30', 'uk' => null, 'eu' => null]),
        ];
        $variants = brmMap($rows, ['stem' => 'Workman Trouser'])->product->variants;
        $bySize = collect($variants)->mapWithKeys(fn ($variant): array => [$variant->shoeSize => $variant->sizeSort]);

        expect($bySize->keys()->all())->toBe(['32 Long', '32 Short', '30 Regular'])
            ->and($bySize['30 Regular'])->toBeLessThan($bySize['32 Short'])
            ->and($bySize['32 Short'])->toBeLessThan($bySize['32 Long']);
    });
});

describe('prices', function (): void {
    it('prices a pair or an item at the cost times the markup whatever the purchase multiple is', function (): void {
        $variant = brmMap([brmRow(['section' => 'Latex Grip Gloves', 'price' => '1.13', 'multiple' => '12', 'size' => '09'])], ['stem' => 'Latex Gripper Glove'])->product->variants[0];

        expect($variant->costPrice)->toBe(113)->and($variant->price)->toBe(170);
    });

    it('uses the markup set for the vendor', function (): void {
        config()->set('vendorsync.vendors.BR.markup', '2.0');

        expect(brmMap([brmRow()])->product->variants[0]->price)->toBe(4610);
    });

    it('does not import a row with no usable price, and drafts a product left with none', function (): void {
        $result = brmMap([brmRow(['price' => '#N/A'])]);

        expect($result->product->variants)->toBe([])
            ->and($result->product->draftReasons)->toBe([DraftReason::NO_SELLABLE_PRICE])
            ->and(implode(' ', $result->messages))->toContain('with no cost');
    });

    it('treats a purchase multiple of #N/A as nothing', function (): void {
        $variant = brmMap([brmRow(['multiple' => '#N/A'])])->product->variants[0];

        expect($variant->price)->toBe(3458);
    });
});

describe('names', function (): void {
    it('shows the packing only when the same name is sold packed another way', function (): void {
        $plain = brmMap([brmRow()], ['packaging' => 'boxed', 'sharedName' => false])->product;
        $shared = brmMap([brmRow()], ['packaging' => 'boxed', 'sharedName' => true])->product;
        $sharedWithoutPacking = brmMap([brmRow()], ['packaging' => null, 'sharedName' => true])->product;

        expect($plain->name)->toBe('Carson Composite Trainer')
            ->and($shared->name)->toBe('Carson Composite Trainer (boxed)')
            ->and($shared->label)->toBe('Blackrock Carson Composite Trainer (boxed) [carson-composite-trainer]')
            ->and($sharedWithoutPacking->name)->toBe('Carson Composite Trainer');
    });

    it('marks a ladies product as women and anything else as unisex', function (): void {
        $ladies = brmMap([brmRow(['section' => 'Traditional Safety Footwear'])], ['stem' => 'Madison Ladies Boot'])->product;

        expect($ladies->gender)->toBe('Women')->and(brmMap([brmRow()])->product->gender)->toBe('Unisex');
    });
});

describe('categories', function (): void {
    it('places a product by its price list section and name', function (string $section, string $stem, string $leaf): void {
        $product = brmMap([brmRow(['section' => $section, 'size' => null, 'uk' => null, 'eu' => null, 'colour' => 'Black'])], ['stem' => $stem])->product;

        expect($product->collections)->toBe([$leaf]);
    })->with([
        ['Safety Trainers', 'Austin Composite Trainer', 'safety-trainers'],
        ['Safety Shoes', 'Gibson Shoe', 'safety-shoes'],
        ['Traditional Safety Footwear', 'Malvern Hiker', 'safety-boots'],
        ['Traditional Safety Footwear', 'Madison Ladies Shoe', 'safety-shoes'],
        ['Waterproof Safety Footwear', 'Dakota Waterproof Boot', 'safety-boots'],
        ['Waterproof Safety Footwear', 'Lincoln Waterproof Metatarsal Boot', 'metal-free-metatarsal'],
        ['Waterproof Safety Footwear', 'Force Waterproof Composite Boot', 'metal-free-metatarsal'],
        ['Composite (metal-free) Safety Footwear', 'Carson Composite Hiker', 'metal-free-metatarsal'],
        ['Wellingtons', 'Safety Wellington', 'safety-wellingtons'],
        ['Tactical Footwear', 'Tactical Ranger Hiker', 'tactical-footwear'],
        ['Hygiene Safety Footwear', 'Hygiene Clog', 'hygiene-footwear'],
        ['Disposable Gloves', 'Powdered Disposable Vinyl Gloves', 'gloves'],
        ['Precision Handling Gloves', 'Bromine-LC Glove', 'gloves'],
        ['Coats & Bodywarmers', 'Hi-Vis PU Rain Jacket', 'high-visibility'],
        ['Knitwear', 'Hi-Vis Hooded Sweatshirt', 'high-visibility'],
        ['Trousers', 'Hi-Vis PU Rain Trousers', 'high-visibility'],
        ['Trousers & Shorts', 'Workman Shorts', 'trousers-shorts'],
        ['Disposable Coveralls', 'Economy Disposable Coverall', 'coveralls'],
        ['Respiratory Protection', 'FFP3 Disposable Respirator Moulded', 'respiratory-protection'],
        ['Eye Protection', 'Direct Vent Goggle', 'eye-face-protection'],
        ['Ear Protection', 'Foam Ear Plugs 5 Pairs', 'hearing-protection'],
        ['Head Protection', '6 Point Harness Safety Helmet', 'hard-hats-helmets'],
        ['Head Protection', 'Navy Sports Bump Cap', 'hard-hats-helmets'],
        ['Head Protection', 'Hi Vis Knitted Beanie Hat', 'hats-beanies-scarves'],
        ['Thermal Clothing', 'HEAT Thermal Vest', 'base-layers'],
        ['Thermal Clothing', 'HEAT Thermal Leggings', 'base-layers'],
        ['Thermal Clothing', 'HEAT Microfleece', 'jackets-fleeces'],
        ['Thermal Clothing', 'HEAT Thermal Neckwarmer', 'hats-beanies-scarves'],
        ['Thermal Clothing', 'Black Thinsulate Lined Woolly Gloves', 'gloves'],
        ['Thermal Clothing', 'HEAT Thermal Socks', 'socks'],
        ['Thermal Clothing', 'HEAT Foil Insoles', 'insoles-laces-shoe-care'],
        ['Other Protective Equipment', 'Premium Gel Filled Knee Pads', 'knee-protection'],
        ['Other Protective Equipment', 'First Aid Kit 10 Person', 'first-aid-medical'],
        ['Other Protective Equipment', '10pk Disposable Overshoes', 'overshoes'],
        ['Other Workwear', 'Cotswold Waterproof Jacket', 'waterproof-weather-protection'],
        ['Other Workwear', 'Boot Socks 3 Pair Pack', 'socks'],
        ['Other Workwear', 'Work Belt', 'other-accessories'],
    ]);

    it('drafts a product whose section is not in the config, or whose name no rule places', function (string $section, string $stem): void {
        $result = brmMap([brmRow(['section' => $section, 'size' => null, 'uk' => null, 'eu' => null])], ['stem' => $stem]);

        expect($result->product->collections)->toBe([])
            ->and($result->product->productType)->toBe('accessories')
            ->and($result->product->draftReasons)->toBe([DraftReason::UNMAPPED_CATEGORY])
            ->and(implode(' ', $result->messages))->toContain('unmapped_category');
    })->with([
        ['A Section Rodo Added', 'Anything'],
        ['Thermal Clothing', 'HEAT Something New'],
        ['Other Workwear', 'Something New'],
    ]);

    it('sends every mapped handle to a real leaf of the category tree and never to a retired one', function (): void {
        $handles = collect(config('vendorsync.blackrock.categories'))->flatten()->unique()->values()->all();

        expect(array_diff($handles, CategoryTree::leaves()))->toBe([])
            ->and(array_intersect($handles, CategoryTree::RETIRED))->toBe([]);
    });

    it('puts the three new leaves in the tree with their product types', function (): void {
        expect(CategoryTree::parents()['tactical-footwear'])->toBe('safety-footwear')
            ->and(CategoryTree::parents()['hygiene-footwear'])->toBe('safety-footwear')
            ->and(CategoryTree::parents()['knee-protection'])->toBe('ppe-gear')
            ->and(CategoryTree::productType('tactical-footwear'))->toBe('safety-footwear')
            ->and(CategoryTree::productType('hygiene-footwear'))->toBe('safety-footwear')
            ->and(CategoryTree::productType('knee-protection'))->toBe('ppe');
    });
});

describe('a record', function (): void {
    it('with no rows is an error', function (): void {
        $result = app('vendorsync.mapper.BR')->map(new RawRecord('empty', ['stem' => 'Nothing', 'rows' => []]));

        expect($result->error)->toContain('has no rows')->and($result->product)->toBeNull();
    });

    it('reports the section and the place it was given as a fact', function (): void {
        expect(brmMap([brmRow()])->facts)->toContain(['category', 'Safety Trainers => safety-trainers']);
    });
});

/**
 * @param  array<string, mixed>  $set  Page keys to change.
 * @return array<string, mixed>
 */
function brmPage(string $slug, array $set = []): array
{
    $page = BlackrockPage::parse((string) file_get_contents(VendorSync::fixture("Blackrock/pages/{$slug}.html")), "https://blackrockworkwear.com/product/{$slug}");

    return array_replace($page, $set);
}

/**
 * @param  array<string, mixed>  $page
 */
function brmEnriched(array $page, string $section, string $stem, array $rowSet = [], array $payload = []): MappingResult
{
    return brmMap([brmRow(['section' => $section, ...$rowSet])], ['stem' => $stem, 'page' => $page, 'pageBy' => 'code', ...$payload]);
}

describe('website enrichment', function (): void {
    it('adds the description, the key points, the class, the features, the standard and the toe cap of a footwear page', function (): void {
        $product = brmEnriched(brmPage('carson-composite-safety-trainer'), 'Safety Trainers', 'Carson Composite Trainer')->product;

        expect($product->description)->toStartWith('The Carson composite safety trainer features')
            ->and($product->keyPoints)->toBe([
                'Water resistant leather upper',
                'Lightweight metal-free toe cap and protective midsole',
                'Dual density shock absorbent, anti-slip, anti-static and fuel oil resistant PU sole',
                'Energy absorbing heel reduces foot fatigue',
            ])
            ->and($product->safetyClass)->toBe('S3')
            ->and($product->features)->toBe(['SRC', 'FO', 'E', 'METAL_FREE', 'WRU', 'A'])
            ->and($product->standards)->toBe(['EN ISO 20345'])
            ->and($product->toecap)->toBe('Composite');
    });

    it('keeps the class and features of an occupational boot, and a label with no code as a key point and a fact', function (): void {
        $result = brmEnriched(brmPage('tactical-ranger-hiker'), 'Tactical Footwear', 'Tactical Ranger Hiker');
        $product = $result->product;

        expect($product->collections)->toBe(['tactical-footwear'])
            ->and($product->safetyClass)->toBe('O3')
            ->and($product->features)->toBe(['WR', 'FO', 'HRO', 'SRC', 'E', 'METAL_FREE', 'A'])
            ->and($product->standards)->toBe(['EN ISO 20347'])
            ->and($product->toecap)->toBeNull()
            ->and($product->keyPoints)->toContain('HSL Grip Rated')
            ->and($result->facts)->toContain(['unmapped_feature_label', 'HSL Grip Rated']);
    });

    it('reads the description and key points of a page that is not footwear, and nothing of the footwear fields', function (): void {
        $product = brmEnriched(brmPage('long-sleeve-hi-vis-vest'), 'Waistcoats/Vests', 'Hi-Vis Long Sleeve Waistcoat', ['size' => 'M', 'uk' => null, 'eu' => null, 'colour' => 'Yellow'])->product;

        expect($product->description)->toStartWith("Blackrock's Long Sleeve Hi Vis Vest")
            ->and($product->safetyClass)->toBeNull()
            ->and($product->features)->toBe([])
            ->and($product->standards)->toBe([])
            ->and($product->toecap)->toBeNull()
            ->and($product->keyPoints)->toContain('Rail Industry Standard');
    });

    it('leaves out a label that says nothing about the product', function (): void {
        $product = brmEnriched(brmPage('folding-ear-defender---packaged'), 'Ear Protection', 'Folding Ear Defender', ['size' => null, 'uk' => null, 'eu' => null])->product;

        expect($product->keyPoints)->not->toContain('Retail Packaged');
    });

    it('takes no class from a rating that says n/a, and no more than ten key points', function (): void {
        $page = brmPage('carson-composite-safety-trainer', ['rating' => 'n/a', 'bullets' => array_map(fn (int $i): string => "Point {$i}", range(1, 14))]);
        $product = brmEnriched($page, 'Safety Trainers', 'Carson Composite Trainer')->product;

        expect($product->safetyClass)->toBeNull()
            ->and($product->standards)->toBe([])
            ->and($product->keyPoints)->toHaveCount(10);
    });

    it('enriches nothing without a page, and says so', function (): void {
        $result = brmMap([brmRow()]);

        expect($result->product->description)->toBeNull()
            ->and($result->product->keyPoints)->toBe([])
            ->and($result->product->safetyClass)->toBeNull()
            ->and($result->facts)->toContain(['website_page', 'none']);
    });

    it('reports a page it did not trust, and imports the product as normal', function (): void {
        $result = brmMap([brmRow()], ['page' => null, 'pageBy' => null, 'pageIssue' => 'the product code CF41 fits two pages']);

        expect($result->product->variants)->toHaveCount(1)
            ->and($result->product->description)->toBeNull()
            ->and(implode(' ', $result->messages))->toContain('not enriched from the website, the product code CF41 fits two pages')
            ->and($result->facts)->toContain(['page_issue', 'the product code CF41 fits two pages']);
    });
});

describe('pictures', function (): void {
    /**
     * @param  list<array{0: string, 1: ?string}>  $pictures  `[file name or alt text, ...]` as `[url path, name]`.
     * @return array<string, mixed>
     */
    function brmPictures(array $pictures): array
    {
        return ['images' => array_map(fn (array $picture): array => ['url' => 'https://blackrockworkwear.com/storage/app/uploads/public/'.$picture[0], 'name' => $picture[1], 'fallback' => null], $pictures)];
    }

    it('gives every picture of a one colour product to that colour, the first as the main picture', function (): void {
        $images = brmEnriched(brmPage('carson-composite-safety-trainer'), 'Safety Trainers', 'Carson Composite Trainer')->product->images;

        expect($images)->toHaveCount(14)
            ->and($images[0]->colour)->toBe('Standard')
            ->and($images[0]->role)->toBe('main')
            ->and($images[1]->role)->toBe('detail')
            ->and(array_unique(array_map(fn ($image): string => $image->colour, $images)))->toBe(['Standard'])
            ->and($images[0]->url)->toStartWith('https://blackrockworkwear.com/storage/app/uploads/public/')
            ->and($images[0]->fallbackUrl)->toStartWith('https://blackrockworkwear.com/storage/temp/');
    });

    it('places the pictures of a product in several colours by the colour in the alt text, then by the code in the file name', function (): void {
        $rows = [
            brmRow(['item' => 'CF3202', 'colour' => 'Black/Grey']),
            brmRow(['item' => 'CF3302', 'colour' => 'Black/Yellow']),
        ];
        $page = brmPictures([['a.jpg', 'Black/Grey'], ['b.jpg', 'CF32_01.jpg'], ['c.jpg', 'CF33_01.jpg'], ['d.jpg', 'CF32_02.jpg'], ['e.jpg', 'black/yellow']]);
        $images = brmMap($rows, ['stem' => 'Austin Composite Trainer', 'page' => $page, 'pageBy' => 'code'])->product->images;

        expect(array_map(fn ($image): string => basename($image->url).' '.$image->colour.' '.$image->role, $images))->toBe([
            'a.jpg Black/Grey main',
            'b.jpg Black/Grey detail',
            'c.jpg Black/Yellow main',
            'd.jpg Black/Grey detail',
            'e.jpg Black/Yellow detail',
        ]);
    });

    it('leaves out a picture it cannot place and reports it, and a small thumb crop without a word', function (): void {
        $rows = [brmRow(['item' => 'CF3202', 'colour' => 'Black/Grey']), brmRow(['item' => 'CF3302', 'colour' => 'Black/Yellow'])];
        $page = brmPictures([['a.jpg', 'Black/Grey'], ['x.jpg', null], ['y.jpg', 'XX99_01.jpg'], ['t.jpg', 'thumb_17970_100_100_0_0_crop.jpg']]);
        $result = brmMap($rows, ['stem' => 'Austin Composite Trainer', 'page' => $page, 'pageBy' => 'code']);

        expect($result->product->images)->toHaveCount(1)
            ->and($result->facts)->toContain(['unplaced_image', 'XX99_01.jpg'])
            ->and($result->facts)->toContain(['unplaced_image', 'https://blackrockworkwear.com/storage/app/uploads/public/x.jpg'])
            ->and(array_filter($result->facts, fn (array $fact): bool => str_contains($fact[1], 'thumb_')))->toBe([]);
    });

    it('does not place a picture whose code fits SKUs of two colours', function (): void {
        $rows = [brmRow(['item' => 'CF3202', 'colour' => 'Black/Grey']), brmRow(['item' => 'CF3203', 'colour' => 'Black/Yellow'])];
        $page = brmPictures([['a.jpg', 'CF32_01.jpg']]);

        expect(brmMap($rows, ['stem' => 'Austin Composite Trainer', 'page' => $page, 'pageBy' => 'code'])->product->images)->toBe([]);
    });

    it('lists a picture once', function (): void {
        $page = brmPictures([['a.jpg', 'CF10_01.jpg'], ['a.jpg', 'CF10_01.jpg']]);

        expect(brmMap([brmRow()], ['page' => $page, 'pageBy' => 'code'])->product->images)->toHaveCount(1);
    });

    it('has no pictures without a page', function (): void {
        expect(brmMap([brmRow()])->product->images)->toBe([]);
    });

    it('is one of the vendors whose main pictures are cropped to their subject', function (): void {
        expect(config('vendorsync.images.align.vendors'))->toContain('BR');
    });
});

describe('the video link', function (): void {
    it('carries the page video as a link when it is a direct https MP4 or WebM file', function (string $url, ?string $expected): void {
        expect(brmMap([brmRow()], ['page' => ['video' => $url], 'pageBy' => 'code'])->product->videoUrl)->toBe($expected);
    })->with([
        'mp4' => ['https://blackrockworkwear.com/storage/app/uploads/public/601/816/276/601816276de5f527007961.mp4', 'https://blackrockworkwear.com/storage/app/uploads/public/601/816/276/601816276de5f527007961.mp4'],
        'webm' => ['https://blackrockworkwear.com/clip.WEBM', 'https://blackrockworkwear.com/clip.WEBM'],
        'not a file' => ['https://blackrockworkwear.com/watch?v=1', null],
        'plain http' => ['http://blackrockworkwear.com/clip.mp4', null],
        'a query' => ['https://blackrockworkwear.com/clip.mp4?token=1', null],
    ]);

    it('has no video link without a page or when the page has none', function (): void {
        expect(brmMap([brmRow()])->product->videoUrl)->toBeNull()
            ->and(brmMap([brmRow()], ['page' => ['video' => null], 'pageBy' => 'code'])->product->videoUrl)->toBeNull();
    });
});

describe('feature pictograms', function (): void {
    it('shows the page\'s features in the Features grid Safety Jogger products have, in the page\'s order and the brand\'s words', function (): void {
        $product = brmEnriched(brmPage('carson-composite-safety-trainer'), 'Safety Trainers', 'Carson Composite Trainer')->product;

        // Water Resistant has no icon (the only water icon is the WPA test), so it is a code and a tile, not a pictogram.
        expect($product->pictograms)->toBe([
            'safetytoecap|Composite toe cap',
            'punctureresistant|Protective Midsole',
            'oilandfuelresistantoutsole|Fuel Oil Resistant',
            'slipresistantoutsole|Slip Resistant',
            'heelenergyabsorption|Energy Absorbing Heel',
            'metalfree|Metal Free',
            'antistaticshoe|Anti-static',
        ])->and($product->features)->toContain('WRU');
    });

    it('has no toe cap entry when the page lists none, and shows waterproof and the heat resistant sole', function (): void {
        $product = brmEnriched(brmPage('tactical-ranger-hiker'), 'Tactical Footwear', 'Tactical Ranger Hiker')->product;

        expect($product->pictograms)->not->toContain('safetytoecap|Toe cap')
            ->and(implode(' ', $product->pictograms))->not->toContain('safetytoecap')
            ->and($product->pictograms)->toContain('waterproof|Waterproof')
            ->and($product->pictograms)->toContain('heatresistantoutsole|HRO Sole');
    });

    it('lists a label with an icon once, as a pictogram, and not again as a key point', function (): void {
        $result = brmEnriched(brmPage('blackrock-techguard-pro-cut-d-resistant-gloves'), 'Cut Resistant Grip Gloves', 'Techguard Pro Cut Level D Glove', ['size' => '09', 'uk' => null, 'eu' => null]);

        expect($result->product->pictograms)->toBe(['touchscreen_glove|Touch Screen'])
            ->and($result->product->keyPoints)->not->toContain('Touch Screen')
            ->and($result->product->keyPoints)->toContain('Sandy Latex Coated')
            ->and($result->facts)->toContain(['unmapped_feature_label', 'Sandy Latex Coated'])
            ->and($result->facts)->not->toContain(['unmapped_feature_label', 'Touch Screen']);
    });

    it('has none for a product whose labels have no icon, or without a page', function (): void {
        $vest = brmEnriched(brmPage('long-sleeve-hi-vis-vest'), 'Waistcoats/Vests', 'Hi-Vis Long Sleeve Waistcoat', ['size' => 'M', 'uk' => null, 'eu' => null, 'colour' => 'Yellow'])->product;

        expect($vest->pictograms)->toBe([])
            ->and(brmMap([brmRow()])->product->pictograms)->toBe([]);
    });

    it('keeps a feature label that has neither a code nor an icon, even when the bullets fill the ten key points', function (): void {
        $page = brmPage('carson-composite-safety-trainer', [
            'bullets' => array_map(fn (int $i): string => "Point {$i}", range(1, 14)),
            'features' => [['label' => 'Sleeveless', 'icon' => null], ['label' => 'Toe Cap', 'icon' => null]],
        ]);
        $points = brmEnriched($page, 'Safety Trainers', 'Carson Composite Trainer')->product->keyPoints;

        expect($points)->toHaveCount(10)->and($points)->toContain('Sleeveless')->and($points[0])->toBe('Point 1');
    });

    it('uses only icons that are in the pictogram folder', function (): void {
        foreach (config('vendorsync.blackrock.pictogram_labels') as $label => $icon) {
            expect(public_path("images/pictograms/{$icon}.png"))->toBeFile("the icon for {$label}");
        }
    });
});
