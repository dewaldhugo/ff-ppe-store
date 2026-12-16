<?php

declare(strict_types=1);

use App\Domain\VendorSync\Blackrock\BlackrockRobots;
use App\Domain\VendorSync\Blackrock\BlackrockRodoFetcher;
use App\Domain\VendorSync\Blackrock\BlackrockRodoPage;
use App\Domain\VendorSync\Blackrock\BlackrockRodoProduct;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/*
 * Rodo's web shop as the second source for the Blackrock products the brand website has no page for: the parser, the page composer,
 * the snapshot fetcher and command, the source and the mapper. The shop answers are small copies of real ones; no test calls the
 * live shop.
 */

/**
 * One product of the shop's answer, as the real shop returns it (a list with no `<ul>`, a pasted style, pictures listed backwards).
 *
 * @param  array<string, mixed>  $set
 * @return array<string, mixed>
 */
function brrProduct(array $set = []): array
{
    return array_replace([
        'id' => 'SF0303',
        'title' => 'Blackrock Gibson Safety Shoes - size 3',
        'exists' => true,
        'description' => '<style>.x{color:red}</style><br id="isPasted">Ideal for managers, the Gibson shoe has a leather upper.<br><br>It is a uniform safety shoe.<br><br><ul><li>Leather upper with padded ankle</li><li>Steel toe cap and protective midsole</li><li>Dual density shock absorbent, anti-slip, anti-static and fuel oil resistant PU sole</li><li>Energy absorbing heel reduces foot fatigue</li><li>Conforms to EN20345:2011 SBP SRC</li></ul>',
        'barCodes' => [['code' => '5019200001200']],
        'attachments' => [
            ['type' => 'LOCAL_FILE', 'title' => 'footwear multi language user information sheet.pdf', 'url' => '/product/attachment/SF0303/footwear%20multi%20language%20user%20information%20sheet.pdf'],
            ['type' => 'LOCAL_FILE', 'title' => 'sf03 ce doc.pdf', 'url' => '/product/attachment/SF0303/sf03%20ce%20doc.pdf'],
            ['type' => 'LOCAL_FILE', 'title' => 'sf03 product data sheet.pdf', 'url' => '/product/attachment/SF0303/sf03 product data sheet.pdf'],
        ],
        'media' => [
            ['large' => '/product/image/large/sf0303_03.jpg', 'medium' => '/product/image/medium/sf0303_03.jpg'],
            ['large' => '/product/image/large/SF0303_SF03_label.jpg', 'medium' => '/product/image/medium/SF0303_SF03_label.jpg'],
            ['large' => '/product/image/large/sf0303_01.jpg', 'medium' => '/product/image/medium/sf0303_01.jpg'],
            ['large' => '/product/image/large/sf0303_02.jpg', 'medium' => '/product/image/medium/sf0303_02.jpg'],
            ['url' => 'https://rodo.co.uk/videos/sf03.mp4'],
        ],
    ], $set);
}

/** @return array<string, mixed> A saved record, as the fetcher writes it. */
function brrRecord(string $sku, array $set = []): array
{
    return array_replace(BlackrockRodoProduct::parse(brrProduct(['id' => $sku]), 'https://rodo.co.uk'), ['fetched_at' => '2026-12-16T10:00:00+00:00'], $set);
}

/** @return array<string, string> A price list row of the composer's input. */
function brrRow(string $item, string $colour = '', string $barcode = '5019200001200'): array
{
    return ['item' => $item, 'colour' => $colour, 'barcode' => $barcode];
}

describe('the shop product parser', function (): void {
    it('reads the description, the bullets, the rating, the pictures in order, the data sheet and the barcode', function (): void {
        $record = BlackrockRodoProduct::parse(brrProduct(), 'https://rodo.co.uk');

        expect($record['sku'])->toBe('SF0303')
            ->and($record['description'])->toBe("Ideal for managers, the Gibson shoe has a leather upper.\n\nIt is a uniform safety shoe.")
            ->and($record['bullets'])->toBe([
                'Leather upper with padded ankle',
                'Steel toe cap and protective midsole',
                'Dual density shock absorbent, anti-slip, anti-static and fuel oil resistant PU sole',
                'Energy absorbing heel reduces foot fatigue',
            ])
            ->and($record['rating'])->toBe('EN20345:2011 SBP SRC')
            ->and(array_column($record['images'], 'name'))->toBe(['sf0303_01', 'sf0303_02', 'sf0303_03'])
            ->and($record['images'][0])->toBe(['url' => 'https://rodo.co.uk/product/image/large/sf0303_01.jpg', 'name' => 'sf0303_01', 'fallback' => 'https://rodo.co.uk/product/image/medium/sf0303_01.jpg'])
            ->and($record['spec_url'])->toBe('https://rodo.co.uk/product/attachment/SF0303/sf03%20product%20data%20sheet.pdf')
            ->and($record['video'])->toBe('https://rodo.co.uk/videos/sf03.mp4')
            ->and($record['barcodes'])->toBe(['5019200001200']);
    });

    it('reads a list that has no ul, drops a standard that is not footwear, and keeps no rating bullet in the key points', function (): void {
        $html = '<br>Ideal for dry handling.<br><br><li>PU coating</li><li>Certified to EN388 2.1.2.1.X and EN21420</li>';
        $record = BlackrockRodoProduct::parse(brrProduct(['description' => $html]), 'https://rodo.co.uk');

        expect($record['description'])->toBe('Ideal for dry handling.')
            ->and($record['bullets'])->toBe(['PU coating', 'Certified to EN388 2.1.2.1.X and EN21420'])
            ->and($record['rating'])->toBeNull();
    });

    it('has no data sheet when the only files are declarations or the user information sheet', function (): void {
        $record = BlackrockRodoProduct::parse(brrProduct(['attachments' => [['title' => 'sf03 ce doc.pdf', 'url' => '/product/attachment/SF0303/sf03%20ce%20doc.pdf']]]), 'https://rodo.co.uk');

        expect($record['spec_url'])->toBeNull();
    });

    it('gives nothing for a product the shop says does not exist, or with no id', function (): void {
        expect(BlackrockRodoProduct::parse(brrProduct(['exists' => false]), 'https://rodo.co.uk'))->toBeNull()
            ->and(BlackrockRodoProduct::parse(brrProduct(['id' => '']), 'https://rodo.co.uk'))->toBeNull();
    });
});

describe('the page composer', function (): void {
    it('builds a page of the shape the mapper reads, with the text of the first SKU and no feature labels', function (): void {
        $result = BlackrockRodoPage::compose([brrRow('SF0303'), brrRow('SF0304')], ['SF0303' => brrRecord('SF0303'), 'SF0304' => brrRecord('SF0304')], config('vendorsync.blackrock'));
        $page = $result['page'];

        expect($page['source'])->toBe('rodo')
            ->and($page['slug'])->toBe('rodo-SF0303')
            ->and($page['title'])->toBe('Gibson Safety Shoes')
            ->and($page['rating'])->toBe('EN20345:2011 SBP SRC')
            ->and($page['features'])->toBe([])
            ->and($page['spec_url'])->toContain('product%20data%20sheet.pdf')
            ->and($result['issue'])->toBeNull();
    });

    it('takes the pictures of one SKU of each colour, named after the SKU so the colour is found', function (): void {
        $shop = ['B1' => brrRecord('B1'), 'B2' => brrRecord('B2'), 'W1' => brrRecord('W1', ['images' => []]), 'W2' => brrRecord('W2')];
        $rows = [brrRow('B1', 'Black'), brrRow('B2', 'Black'), brrRow('W1', 'White'), brrRow('W2', 'White')];

        $names = array_column(BlackrockRodoPage::compose($rows, $shop, config('vendorsync.blackrock'))['page']['images'], 'name');

        // Black from B1 only (its sizes show the same shoe); White from W2 because W1 has no pictures.
        expect($names)->toBe(['B1_01', 'B1_02', 'B1_03', 'W2_01', 'W2_02', 'W2_03']);
    });

    it('stops at the most pictures a colour may have', function (): void {
        config()->set('vendorsync.blackrock.rodo.max_images_per_colour', 2);

        $page = BlackrockRodoPage::compose([brrRow('SF0303')], ['SF0303' => brrRecord('SF0303')], config('vendorsync.blackrock'))['page'];

        expect($page['images'])->toHaveCount(2);
    });

    it('refuses a SKU whose barcode is not the price list barcode, and says why when none is left', function (): void {
        $result = BlackrockRodoPage::compose([brrRow('SF0303', '', '5019299999999')], ['SF0303' => brrRecord('SF0303')], config('vendorsync.blackrock'));

        expect($result['page'])->toBeNull()
            ->and($result['issue'])->toContain('SF0303')->and($result['issue'])->toContain('5019200001200');
    });

    it('makes no page for a product the shop has no SKU of', function (): void {
        $result = BlackrockRodoPage::compose([brrRow('NOPE1')], ['SF0303' => brrRecord('SF0303')], config('vendorsync.blackrock'));

        expect($result)->toBe(['page' => null, 'issue' => null]);
    });
});

describe('robots.txt', function (): void {
    it('allows what no rule forbids, and forbids what a longer rule does', function (): void {
        $robots = "User-agent: *\nDisallow: /admin\nDisallow: /api/secret\nAllow: /api\n";

        expect(BlackrockRobots::allows($robots, 'CatalogueSync/1.0', '/api/graph'))->toBeTrue()
            ->and(BlackrockRobots::allows($robots, 'CatalogueSync/1.0', '/api/secret'))->toBeFalse()
            ->and(BlackrockRobots::allows($robots, 'CatalogueSync/1.0', '/admin/x'))->toBeFalse();
    });
});

/** Fakes the shop: robots.txt and the GraphQL address, which answers with the products of `$known` that were asked for. */
function brrFakeShop(array $known, string $robots = "User-agent: *\nDisallow: /admin\n"): void
{
    Http::fake([
        'https://rodo.co.uk/robots.txt' => Http::response($robots),
        'https://rodo.co.uk/api/graph' => function ($request) use ($known) {
            preg_match('/ids: (\[[^\]]*\])/', (string) $request['query'], $match);
            $asked = (array) json_decode($match[1], true);

            return Http::response(['data' => ['catalog' => ['products' => ['products' => array_values(array_intersect_key($known, array_flip($asked)))]]]]);
        },
        '*' => Http::response('', 404),
    ]);
}

describe('the snapshot fetcher and command', function (): void {
    beforeEach(function (): void {
        $this->rodo = storage_path('framework/testing/vendorsync/rodo');
        File::deleteDirectory($this->rodo);
        config()->set('vendorsync.blackrock.rodo.path', $this->rodo);
        config()->set('vendorsync.blackrock.rodo.throttle_ms', 0);
    });

    it('saves a file per SKU the shop knows, reports the ones it does not, and keeps saved ones unless asked again', function (): void {
        brrFakeShop(['SF0303' => brrProduct(), 'SF0304' => brrProduct(['id' => 'SF0304'])]);

        $result = app(BlackrockRodoFetcher::class)->run(['SF0303', 'SF0304', 'GONE1']);

        expect($result['saved'])->toBe(2)->and($result['missing'])->toBe(['GONE1'])->and($result['failed'])->toBe([])
            ->and(json_decode((string) file_get_contents($this->rodo.'/SF0303.json'), true)['rating'])->toBe('EN20345:2011 SBP SRC');

        expect(app(BlackrockRodoFetcher::class)->run(['SF0303', 'SF0304']))->toMatchArray(['saved' => 0, 'kept' => 2])
            ->and(app(BlackrockRodoFetcher::class)->run(['SF0303'], true))->toMatchArray(['saved' => 1, 'kept' => 0]);
    });

    it('asks for 100 SKUs a request at most, and reports a batch that fails without stopping the rest', function (): void {
        config()->set('vendorsync.blackrock.rodo.batch_size', 1);
        Http::fake([
            'https://rodo.co.uk/robots.txt' => Http::response(''),
            'https://rodo.co.uk/api/graph' => Http::sequence()->push('Oops', 500)->push(['data' => ['catalog' => ['products' => ['products' => [brrProduct(['id' => 'B2'])]]]]]),
        ]);

        $result = app(BlackrockRodoFetcher::class)->run(['B1', 'B2']);

        expect($result['failed'])->toHaveKey('B1')->and($result['saved'])->toBe(1);
        Http::assertSentCount(3);
    });

    it('reads nothing when robots.txt forbids the address', function (): void {
        brrFakeShop([], "User-agent: *\nDisallow: /api\n");

        expect(fn () => app(BlackrockRodoFetcher::class)->run(['SF0303']))->toThrow(SourceAborted::class, 'does not allow /api/graph');
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/api/graph'));
    });

    it('reads only the SKUs of the products with no website page, unless --all', function (): void {
        $directory = brFolder();
        brFiles($directory, ['Safety Trainers', brPriceRow(), 'Latex Grip Gloves', brPriceRow(['Description' => 'Latex Gripper Glove - carded - Size 09', 'Product code' => '5401209', 'Barcode' => 5019200323678, 'Price' => 0.5])], [brStockRow()]);
        config()->set('vendorsync.blackrock.rodo.path', $this->rodo);
        File::ensureDirectoryExists($directory.'/web');
        file_put_contents($directory.'/web/carson.json', json_encode(['slug' => 'carson', 'title' => 'Carson Composite Trainer', 'code' => 'CF10']));
        brrFakeShop(['5401209' => brrProduct(['id' => '5401209', 'barCodes' => [['code' => '5019200323678']]]), 'CF1008' => brrProduct(['id' => 'CF1008'])]);

        $this->artisan('vendorsync:blackrock-rodo')->expectsOutputToContain('1 SKU(s) to read')->expectsOutputToContain('1 saved')->assertSuccessful();

        expect(is_file($this->rodo.'/5401209.json'))->toBeTrue()->and(is_file($this->rodo.'/CF1008.json'))->toBeFalse();

        $this->artisan('vendorsync:blackrock-rodo', ['--all' => true])->expectsOutputToContain('2 SKU(s) to read')->assertSuccessful();

        expect(is_file($this->rodo.'/CF1008.json'))->toBeTrue();
    });

    it('fails with the reason when robots.txt forbids the address', function (): void {
        $directory = brFolder();
        brFiles($directory, ['Safety Trainers', brPriceRow()], [brStockRow()]);
        brrFakeShop([], "User-agent: *\nDisallow: /api\n");

        $this->artisan('vendorsync:blackrock-rodo')->expectsOutputToContain('does not allow /api/graph')->assertFailed();
    });
});

describe('the source and the mapper', function (): void {
    function brrSingleProduct(): string
    {
        $directory = brFolder();
        brFiles($directory, ['Safety Trainers', brPriceRow(['Description' => 'Gibson Safety Shoe - Size 03 (Euro 36)', 'Product code' => 'SF0303', 'Barcode' => 5019200001200]), brPriceRow(['Description' => 'Gibson Safety Shoe - Size 04 (Euro 37)', 'Product code' => 'SF0304', 'Barcode' => 5019200001217])], [brStockRow(['Item No.' => 'SF0303', 'Barcode' => '5019200001200'])]);
        File::ensureDirectoryExists($directory.'/rodo');

        return $directory;
    }

    it('gives a product with no website page the shop page, and the brand website page still wins', function (): void {
        $directory = brrSingleProduct();
        file_put_contents($directory.'/rodo/SF0303.json', json_encode(brrRecord('SF0303')));

        $record = brRecords()[0];

        expect($record->payload['pageBy'])->toBe('rodo')->and($record->payload['page']['source'])->toBe('rodo');

        File::ensureDirectoryExists($directory.'/web');
        file_put_contents($directory.'/web/gibson.json', json_encode(['slug' => 'gibson', 'title' => 'Gibson Safety Shoe', 'code' => 'SF03']));

        expect(brRecords()[0]->payload['pageBy'])->toBe('code')->and(brRecords()[0]->payload['page']['slug'])->toBe('gibson');
    });

    it('enriches the product from the shop: text, class, standard, features, toe cap, pictograms and the pictures', function (): void {
        $directory = brrSingleProduct();
        file_put_contents($directory.'/rodo/SF0303.json', json_encode(brrRecord('SF0303')));

        $result = app('vendorsync.mapper.BR')->map(brRecords()[0]);
        $product = $result->product;

        expect($product->description)->toStartWith('Ideal for managers')
            ->and($product->safetyClass)->toBe('SBP')
            ->and($product->standards)->toBe(['EN ISO 20345:2011'])
            ->and($product->features)->toContain('SRC', 'FO', 'A', 'E')
            ->and($product->toecap)->toBe('Steel')
            ->and($product->keyPoints)->toContain('Leather upper with padded ankle')
            ->and($product->pictograms)->toBe([
                'safetytoecap|Steel toe cap',
                'punctureresistant|Protective Midsole',
                'oilandfuelresistantoutsole|Fuel Oil Resistant',
                'slipresistantoutsole|Slip Resistant',
                'antistaticshoe|Anti-static',
                'heelenergyabsorption|Energy Absorbing Heel',
            ])
            ->and(array_map(fn ($image): string => $image->role.' '.$image->colour, $product->images))->toBe(['main Standard', 'detail Standard', 'detail Standard'])
            ->and($result->facts)->toContain(['website_page', 'rodo']);
    });

    it('reads the labels from the key points of footwear only, never from the description, and not on a glove', function (): void {
        $directory = brFolder();
        brFiles($directory, ['Latex Grip Gloves', brPriceRow(['Description' => 'Latex Gripper Glove - carded - Size 09', 'Product code' => '5401209', 'Barcode' => 5019200323678, 'Price' => 0.5])], [brStockRow()]);
        File::ensureDirectoryExists($directory.'/rodo');
        file_put_contents($directory.'/rodo/5401209.json', json_encode(brrRecord('5401209', ['barcodes' => ['5019200323678'], 'description' => 'Not waterproof.', 'bullets' => ['Anti-static liner', 'Waterproof to the wrist'], 'rating' => null])));

        $product = app('vendorsync.mapper.BR')->map(brRecords()[0])->product;

        expect($product->pictograms)->toBe([])->and($product->features)->toBe([])->and($product->safetyClass)->toBeNull();
    });

    it('has no shop data and no issue when nothing is saved, or when the barcode disagrees, and the import goes on', function (): void {
        brrSingleProduct();

        expect(brRecords()[0]->payload['page'])->toBeNull();

        file_put_contents(config('vendorsync.blackrock.rodo.path').'/SF0303.json', json_encode(brrRecord('SF0303', ['barcodes' => ['5019299999999']])));

        $record = brRecords()[0];

        expect($record->payload['page'])->toBeNull()->and($record->payload['pageIssue'])->toContain('5019299999999')
            ->and(app('vendorsync.mapper.BR')->map($record)->product->variants)->not->toBeEmpty();
    });

    it('plans the shop data sheet for the product sheet sync', function (): void {
        $directory = brrSingleProduct();
        file_put_contents($directory.'/rodo/SF0303.json', json_encode(brrRecord('SF0303')));

        $page = brRecords()[0]->payload['page'];

        expect($page['spec_url'])->toMatch('#^https://rodo\.co\.uk/product/attachment/SF0303/.+\.pdf$#');
    });
});
