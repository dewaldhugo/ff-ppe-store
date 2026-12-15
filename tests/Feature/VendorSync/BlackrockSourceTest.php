<?php

declare(strict_types=1);

use App\Domain\VendorSync\Blackrock\BlackrockDescription;
use App\Domain\VendorSync\Blackrock\BlackrockSource;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use Illuminate\Support\Facades\File;
use Tests\Support\VendorSync;

/*
 * The Blackrock source and the description parser. The files are written by the tests, from synthetic rows modelled on the two
 * real files (the Rodo customer price list and the stock report); the real files are never a test fixture.
 */

beforeEach(function (): void {
    VendorSync::boot();
});

const BR_PRICE_HEADER = ['Description', 'Product code', 'Brand', 'Barcode', "Catalogue \npage no.*", 'Purchase multiple', 'Price'];

const BR_STOCK_HEADER = ['Item No.', 'Description', 'Barcode', 'Item Category', 'Available Stock', 'Next Est Due Date'];

/**
 * A price list row in header order.
 *
 * @param  array<string, string|int|float|null>  $set
 * @return list<string|int|float|null>
 */
function brPriceRow(array $set = []): array
{
    $row = [
        'Description' => 'Carson Composite Trainer - Size 08 (Euro 42)',
        'Product code' => 'CF1008',
        'Brand' => 'Blackrock',
        'Barcode' => 5019200283781,
        'Purchase multiple' => 1,
        'Price' => 23.05,
        ...$set,
    ];

    return array_map(fn (string $name): string|int|float|null => $row[$name] ?? null, BR_PRICE_HEADER);
}

/**
 * A stock report row in header order.
 *
 * @param  array<string, string>  $set
 * @return list<string>
 */
function brStockRow(array $set = []): array
{
    $row = [
        'Item No.' => 'CF1008',
        'Description' => 'Blackrock Carson Composite Safety Trainers - size 8',
        'Barcode' => '5019200283781',
        'Item Category' => 'Footwear',
        'Available Stock' => '1222',
        'Next Est Due Date' => 'Mid Dec',
        ...$set,
    ];

    return array_map(fn (string $name): string => $row[$name], BR_STOCK_HEADER);
}

/** The cells above the header of the real sheet: the customer account, the account manager line. */
function brSheetTop(): array
{
    return [['FRON0300', null, null, null, null, null, 46371.34], ['FRONTLINE SAFETY GEAR', 'Rodo'], ['2026 Customer Price list']];
}

function brColumnLetters(int $index): string
{
    $letters = '';

    for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
        $letters = chr(65 + ($number - 1) % 26).$letters;
    }

    return $letters;
}

/**
 * A minimal one-sheet .xlsx (the sheet is named like the real one), shared strings in one part.
 *
 * @param  list<list<string|int|float|null>>  $rows
 */
function brWriteXlsx(string $path, array $rows, string $sheetName = 'Rodo Price List'): string
{
    $shared = [];
    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $relationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $xmlDecl = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $body = '';

    foreach ($rows as $rowIndex => $cells) {
        $number = $rowIndex + 1;

        if ($cells === []) {
            $body .= '<row r="'.$number.'"/>';

            continue;
        }

        $body .= '<row r="'.$number.'">';

        foreach ($cells as $index => $value) {
            if ($value === null) {
                continue;
            }

            $reference = brColumnLetters($index).$number;

            if (is_string($value)) {
                $shared[] = $value;
                $body .= '<c r="'.$reference.'" t="s"><v>'.(count($shared) - 1).'</v></c>';
            } else {
                $body .= '<c r="'.$reference.'"><v>'.$value.'</v></c>';
            }
        }

        $body .= '</row>';
    }

    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', $xmlDecl.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
    $zip->addFromString('xl/worksheets/sheet1.xml', $xmlDecl.'<worksheet xmlns="'.$main.'"><sheetData>'.$body.'</sheetData></worksheet>');
    $zip->addFromString('xl/workbook.xml', $xmlDecl.'<workbook xmlns="'.$main.'" xmlns:r="'.$relationships.'"><sheets><sheet name="'.htmlspecialchars($sheetName, ENT_XML1).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', $xmlDecl.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$relationships.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');

    $strings = implode('', array_map(fn (string $text): string => '<si><t xml:space="preserve">'.htmlspecialchars($text, ENT_XML1).'</t></si>', $shared));
    $zip->addFromString('xl/sharedStrings.xml', $xmlDecl.'<sst xmlns="'.$main.'" count="'.count($shared).'" uniqueCount="'.count($shared).'">'.$strings.'</sst>');
    $zip->close();

    return $path;
}

/** The folder the source reads, emptied, and set as the incoming path. */
function brFolder(): string
{
    $directory = VendorSync::path('blackrock');
    File::deleteDirectory($directory);
    File::ensureDirectoryExists($directory);
    config()->set('vendorsync.blackrock.incoming_path', $directory);
    config()->set('vendorsync.blackrock.max_age_hours', 0);
    config()->set('vendorsync.blackrock.web.path', $directory.DIRECTORY_SEPARATOR.'web');
    config()->set('vendorsync.blackrock.page_overrides', []);

    return $directory;
}

/**
 * Both files, written into the incoming folder. `$priceRows` go under the header, in order; a plain string row is a section
 * heading (its text alone in the first column), as in the real sheet.
 *
 * @param  list<list<string|int|float|null>|string>  $priceRows
 * @param  list<list<string>>  $stockRows
 */
function brFiles(string $directory, array $priceRows, array $stockRows, string $priceName = 'Price List.xlsx', string $stockName = 'Stock Report.csv'): void
{
    $rows = [...brSheetTop(), BR_PRICE_HEADER];

    foreach ($priceRows as $row) {
        $rows[] = is_string($row) ? [$row] : $row;
    }

    $rows[] = ['*refers to Edition 8 Update catalogue pages'];

    brWriteXlsx($directory.DIRECTORY_SEPARATOR.$priceName, $rows);

    $handle = fopen($directory.DIRECTORY_SEPARATOR.$stockName, 'wb');
    fputcsv($handle, BR_STOCK_HEADER, ',', '"', '');

    foreach ($stockRows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }

    fclose($handle);
}

/**
 * @return list<RawRecord>
 */
function brRecords(): array
{
    return iterator_to_array((new BlackrockSource(config('vendorsync.blackrock')))->fetch()->records, false);
}

describe('the description parser', function (): void {
    it('takes a description apart', function (string $description, array $expected): void {
        $parsed = BlackrockDescription::parse($description);

        expect([
            'stem' => $parsed->stem,
            'colour' => $parsed->colour,
            'leg' => $parsed->leg,
            'packaging' => $parsed->packaging,
            'size' => $parsed->size,
            'uk' => $parsed->uk,
            'eu' => $parsed->eu,
            'unparsed' => $parsed->unparsed,
        ])->toBe(array_replace([
            'stem' => '', 'colour' => null, 'leg' => null, 'packaging' => null, 'size' => null, 'uk' => null, 'eu' => null, 'unparsed' => [],
        ], $expected));
    })->with([
        'a shoe, UK and EU size' => ['Carson Composite Trainer - Size 08 (Euro 42)', ['stem' => 'Carson Composite Trainer', 'size' => '08 (Euro 42)', 'uk' => '08', 'eu' => '42']],
        'a half size' => ['Pendle Composite Dealer Boot - black - Size 06.5 (Euro 40)', ['stem' => 'Pendle Composite Dealer Boot', 'colour' => 'black', 'size' => '06.5 (Euro 40)', 'uk' => '06.5', 'eu' => '40']],
        'a double space before the hyphen' => ['Tactical Officer Shoe  - Size 03 (Euro 36)', ['stem' => 'Tactical Officer Shoe', 'size' => '03 (Euro 36)', 'uk' => '03', 'eu' => '36']],
        'a garment size' => ['Hi-Vis Waistcoat - Yellow - Size 2XL', ['stem' => 'Hi-Vis Waistcoat', 'colour' => 'Yellow', 'size' => '2XL']],
        'two colours' => ['Premium Hi-Vis Waistcoat - Yellow/Blue - Size M', ['stem' => 'Premium Hi-Vis Waistcoat', 'colour' => 'Yellow/Blue', 'size' => 'M']],
        'a colour and a leg length' => ['Workman Trouser - Navy, regular leg - Size 30', ['stem' => 'Workman Trouser', 'colour' => 'Navy', 'leg' => 'Regular', 'size' => '30']],
        'a waist and a leg letter' => ['Hi-Vis Polycotton Trousers - Yellow - 30"L', ['stem' => 'Hi-Vis Polycotton Trousers', 'colour' => 'Yellow', 'leg' => 'Long', 'size' => '30']],
        'packaging after the size' => ['Breeze Trainer - Size 03 (Euro 36) - boxed', ['stem' => 'Breeze Trainer', 'packaging' => 'boxed', 'size' => '03 (Euro 36)', 'uk' => '03', 'eu' => '36']],
        'packaging before the size' => ['Latex Gripper Glove - box 30 pairs - Size 08', ['stem' => 'Latex Gripper Glove', 'packaging' => 'box 30 pairs', 'size' => '08']],
        'a pack count' => ['FFP2 Disposable Respirator Fold Flat - 20pk', ['stem' => 'FFP2 Disposable Respirator Fold Flat', 'packaging' => '20pk']],
        'a single' => ['FFP2 Disposable Respirator Fold Flat - Single', ['stem' => 'FFP2 Disposable Respirator Fold Flat', 'packaging' => 'single']],
        'a carded bag with a size word and no size' => ['Dextra Touch Disposable Nitrile Gloves - Bag 10 (carded) - Size', ['stem' => 'Dextra Touch Disposable Nitrile Gloves', 'packaging' => 'bag 10 (carded)']],
        'an age range' => ['Child Hi-Vis Waistcoat - 4-6 years', ['stem' => 'Child Hi-Vis Waistcoat', 'size' => '4-6 years']],
        'no separator at all' => ['Basic Ear Defender', ['stem' => 'Basic Ear Defender']],
        'a part that is nothing known stays unparsed' => ['Machine Glove - Fingerless', ['stem' => 'Machine Glove', 'unparsed' => ['Fingerless']]],
    ]);

    it('never merges two things it does not understand into one product', function (): void {
        $smoke = BlackrockDescription::parse('Clear Basic Safety Spectacle - Smoke');
        $clear = BlackrockDescription::parse('Clear Basic Safety Spectacle');

        expect($smoke->productKey())->not->toBe($clear->productKey())
            ->and($smoke->productName())->toBe('Clear Basic Safety Spectacle - Smoke')
            ->and($clear->productName())->toBe('Clear Basic Safety Spectacle');
    });

    it('keeps a product packed two ways as two products', function (): void {
        expect(BlackrockDescription::parse('Breeze Trainer - Size 03 (Euro 36) - boxed')->productKey())
            ->not->toBe(BlackrockDescription::parse('Breeze Trainer - Size 03 (Euro 36) - drawstring bag')->productKey());
    });
});

describe('the Blackrock source', function (): void {
    it('flags a product whose name another product shares, so the mapper can show how it is packed', function (): void {
        $directory = brFolder();
        brFiles($directory, [
            'Safety Trainers',
            brPriceRow(['Description' => 'Breeze Trainer - Size 03 (Euro 36) - boxed', 'Product code' => 'BZ1']),
            brPriceRow(['Description' => 'Breeze Trainer - Size 03 (Euro 36) - drawstring bag', 'Product code' => 'BZ2']),
            brPriceRow(['Description' => 'Carson Composite Trainer - Size 08 (Euro 42)', 'Product code' => 'CF1008']),
        ], [brStockRow()]);

        $flags = collect(brRecords())->mapWithKeys(fn ($record): array => [$record->externalId => $record->payload['sharedName'] ?? null])->all();

        expect($flags)->toBe(['breeze-trainer-boxed' => true, 'breeze-trainer-drawstring-bag' => true, 'carson-composite-trainer' => false]);
    });

    it('attaches the saved website page whose code fits the product, and none when there is no snapshot', function (): void {
        $directory = brFolder();
        brFiles($directory, [
            'Composite (metal-free) Safety Footwear',
            brPriceRow(['Description' => 'Carson Composite Trainer - Size 02 (Euro 35)', 'Product code' => 'CF1002']),
            brPriceRow(['Description' => 'Carson Composite Trainer - Size 03 (Euro 36)', 'Product code' => 'CF1003']),
        ], [brStockRow()]);

        expect(brRecords()[0]->payload['page'])->toBeNull()->and(brRecords()[0]->payload['pageBy'])->toBeNull();

        File::ensureDirectoryExists($directory.DIRECTORY_SEPARATOR.'web');
        file_put_contents($directory.DIRECTORY_SEPARATOR.'web'.DIRECTORY_SEPARATOR.'carson-composite-safety-trainer.json', json_encode(['slug' => 'carson-composite-safety-trainer', 'title' => 'Carson Composite Trainer', 'code' => 'CF10']));
        file_put_contents($directory.DIRECTORY_SEPARATOR.'web'.DIRECTORY_SEPARATOR.'notes.json', 'not a page');

        $record = brRecords()[0];

        expect($record->payload['page']['slug'])->toBe('carson-composite-safety-trainer')
            ->and($record->payload['pageBy'])->toBe('code')
            ->and($record->payload['pageIssue'])->toBeNull();
    });

    it('groups the Blackrock rows into products, each SKU with its parsed parts, its section and its stock row', function (): void {
        $directory = brFolder();
        brFiles($directory, [
            'Composite (metal-free) Safety Footwear',
            brPriceRow(),
            brPriceRow(['Description' => 'Carson Composite Trainer - Size 09 (Euro 43)', 'Product code' => 'CF1009', 'Barcode' => 5019200283798, 'Price' => 23.1]),
            'Latex Grip Gloves',
            brPriceRow(['Description' => 'Latex Gripper Glove - carded - Size 09', 'Product code' => '5401209', 'Barcode' => 5019200323678, 'Purchase multiple' => 12, 'Price' => 0.5]),
        ], [
            brStockRow(),
            brStockRow(['Item No.' => 'CF1009', 'Barcode' => '5019200283798', 'Available Stock' => '1547', 'Next Est Due Date' => 'TBC']),
        ]);

        $records = brRecords();

        expect($records)->toHaveCount(2);

        $carson = $records[0];

        expect($carson->externalId)->toBe('carson-composite-trainer')
            ->and($carson->name)->toBe('Carson Composite Trainer')
            ->and($carson->payload['stem'])->toBe('Carson Composite Trainer')
            ->and($carson->payload['sections'])->toBe(['Composite (metal-free) Safety Footwear'])
            ->and($carson->payload['rows'])->toHaveCount(2)
            ->and($carson->payload['rows'][0])->toMatchArray([
                'item' => 'CF1008',
                'barcode' => '5019200283781',
                'multiple' => '1',
                'price' => '23.05',
                'section' => 'Composite (metal-free) Safety Footwear',
                'size' => '08 (Euro 42)',
                'uk' => '08',
                'eu' => '42',
                'colour' => null,
                'stock' => ['qty' => '1222', 'due' => 'Mid Dec', 'category' => 'Footwear', 'barcode' => '5019200283781', 'description' => 'Blackrock Carson Composite Safety Trainers - size 8'],
            ])
            ->and($carson->payload['rows'][1]['stock']['qty'])->toBe('1547');

        $glove = $records[1];

        expect($glove->externalId)->toBe('latex-gripper-glove-carded')
            ->and($glove->payload['packaging'])->toBe('carded')
            ->and($glove->payload['sections'])->toBe(['Latex Grip Gloves'])
            ->and($glove->payload['rows'][0])->toMatchArray(['multiple' => '12', 'price' => '0.5', 'stock' => null]);
    });

    it('reads only the Blackrock brand from a price list that holds every Rodo brand', function (): void {
        $directory = brFolder();
        brFiles($directory, [
            'Gloves',
            brPriceRow(['Description' => 'Baratec Latex Gripper Glove - Size 08', 'Product code' => 'BAR1', 'Brand' => 'Baratec']),
            brPriceRow(['Description' => 'ProDec Brush', 'Product code' => 'PRO1', 'Brand' => 'ProDec']),
            brPriceRow(['Brand' => 'BLACKROCK']),
        ], [
            brStockRow(),
            brStockRow(['Item No.' => 'BAR1', 'Description' => 'Baratec Latex Gripper Glove - size 8', 'Barcode' => '1']),
        ]);

        $records = brRecords();

        expect($records)->toHaveCount(1)
            ->and($records[0]->payload['rows'][0]['item'])->toBe('CF1008');
    });

    it('imports a priced SKU the stock report does not list, with no stock row', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow()], [brStockRow(['Item No.' => 'OTHER', 'Description' => 'Blackrock Something Else', 'Barcode' => '9'])]);

        $records = brRecords();

        expect($records[0]->payload['rows'][0]['stock'])->toBeNull();
    });

    it('marks a Blackrock stock row the price list does not have as out of scope, and a repack of a priced SKU as one', function (): void {
        $directory = brFolder();
        brFiles($directory, [
            brPriceRow(['Description' => 'Oxygen-NF Glove - Size 08', 'Product code' => 'BRG10108', 'Barcode' => 5019200293773]),
        ], [
            brStockRow(['Item No.' => 'BRG10108', 'Description' => 'Blackrock Oxygen-NF Gloves Pair - size 8/M', 'Barcode' => '5019200293773']),
            brStockRow(['Item No.' => 'XBRG10108', 'Description' => 'Blackrock Oxygen-NF Gloves Pair - size 8/M (Plain Polybag)', 'Barcode' => '5019200293773']),
            brStockRow(['Item No.' => '8032504', 'Description' => 'Blackrock Hi-Vis T-Shirt - Yellow/Navy size M', 'Barcode' => '5019200334964']),
            brStockRow(['Item No.' => 'BAR1', 'Description' => 'Baratec Latex Gripper Glove - size 8', 'Barcode' => '1']),
        ]);

        $records = brRecords();
        $byId = collect($records)->keyBy('externalId');

        expect($records)->toHaveCount(3)
            ->and($byId['XBRG10108']->outOfScope)->toBe('repack_of_priced')
            ->and($byId['8032504']->outOfScope)->toBe('not_priced')
            ->and($byId->has('BAR1'))->toBeFalse()
            ->and($byId['oxygen-nf-glove']->payload['rows'][0]['stock']['qty'])->toBe('1222');
    });

    it('uses the first row of an item listed twice and reports the repeat', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow(), brPriceRow(['Price' => 99.99])], [brStockRow()]);

        $records = brRecords();

        expect($records)->toHaveCount(2)
            ->and($records[0]->payload['rows'])->toHaveCount(1)
            ->and($records[0]->payload['rows'][0]['price'])->toBe('23.05')
            ->and($records[1]->error)->toContain('listed more than once');
    });

    it('counts every record in the batch total, so the safety threshold counts what the run will see', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow(), brPriceRow(['Price' => 99.99])], [brStockRow(), brStockRow(['Item No.' => 'NEW1', 'Description' => 'Blackrock New', 'Barcode' => '7'])]);

        $batch = (new BlackrockSource(config('vendorsync.blackrock')))->fetch();

        expect($batch->total)->toBe(count(iterator_to_array($batch->records, false)))
            ->and($batch->total)->toBe(3);
    });

    it('reads the newest file of each kind', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow()], [brStockRow()], 'old.xlsx', 'old.csv');
        touch($directory.DIRECTORY_SEPARATOR.'old.xlsx', time() - 600);
        touch($directory.DIRECTORY_SEPARATOR.'old.csv', time() - 600);
        brFiles($directory, [brPriceRow(['Price' => 24.5])], [brStockRow(['Available Stock' => '7'])], 'new.xlsx', 'new.csv');

        $row = brRecords()[0]->payload['rows'][0];

        expect($row['price'])->toBe('24.5')
            ->and($row['stock']['qty'])->toBe('7');
    });

    it('ignores the lock file Excel leaves beside an open workbook', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow()], [brStockRow()]);
        file_put_contents($directory.DIRECTORY_SEPARATOR.'~$Price List.xlsx', 'lock');
        touch($directory.DIRECTORY_SEPARATOR.'~$Price List.xlsx', time() + 30);

        expect(brRecords())->toHaveCount(1);
    });

    it('aborts when a file is missing', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow()], [brStockRow()]);
        unlink($directory.DIRECTORY_SEPARATOR.'Stock Report.csv');

        expect(fn () => brRecords())->toThrow(SourceAborted::class, 'No Blackrock stock report (.csv)');

        File::deleteDirectory($directory);
        File::ensureDirectoryExists($directory);

        expect(fn () => brRecords())->toThrow(SourceAborted::class, 'No Blackrock price list (.xlsx)');
    });

    it('aborts when the price list has no sheet with the expected columns', function (): void {
        $directory = brFolder();
        brWriteXlsx($directory.DIRECTORY_SEPARATOR.'Price List.xlsx', [['Description', 'Product code'], ['x', 'y']]);
        file_put_contents($directory.DIRECTORY_SEPARATOR.'Stock Report.csv', implode(',', BR_STOCK_HEADER)."\n");

        expect(fn () => brRecords())->toThrow(SourceAborted::class, 'does not have a');
    });

    it('aborts when the stock report is missing a column, or has no rows', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow()], []);

        expect(fn () => brRecords())->toThrow(SourceAborted::class, 'has no data rows');

        file_put_contents($directory.DIRECTORY_SEPARATOR.'Stock Report.csv', "Item No.,Description\nCF1008,Blackrock\n");

        expect(fn () => brRecords())->toThrow(SourceAborted::class, 'missing expected columns');
    });

    it('aborts when the price list has no Blackrock rows', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow(['Brand' => 'ProDec'])], [brStockRow()]);

        expect(fn () => brRecords())->toThrow(SourceAborted::class, 'has no Blackrock rows');
    });

    it('reads a stock report that starts with a byte order mark', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow()], [brStockRow()]);
        $path = $directory.DIRECTORY_SEPARATOR.'Stock Report.csv';
        file_put_contents($path, "\xEF\xBB\xBF".file_get_contents($path));

        expect(brRecords()[0]->payload['rows'][0]['stock']['qty'])->toBe('1222');
    });

    it('checks the age of the stock report and never of the price list', function (): void {
        $directory = brFolder();
        brFiles($directory, [brPriceRow()], [brStockRow()]);
        config()->set('vendorsync.blackrock.max_age_hours', 36);
        touch($directory.DIRECTORY_SEPARATOR.'Price List.xlsx', time() - 90 * 3600);

        expect(brRecords())->toHaveCount(1);

        touch($directory.DIRECTORY_SEPARATOR.'Stock Report.csv', time() - 40 * 3600);

        expect(fn () => brRecords())->toThrow(SourceAborted::class, 'Stale Blackrock stock report');

        touch($directory.DIRECTORY_SEPARATOR.'Stock Report.csv', time() + 3 * 3600);

        expect(fn () => brRecords())->toThrow(SourceAborted::class, 'dated in the future');
    });
});

describe('the Blackrock vendor', function (): void {
    it('is registered, with its source bound, a 1 unit stock buffer and no markup of its own', function (): void {
        expect(app('vendorsync.source.BR'))->toBeInstanceOf(BlackrockSource::class)
            ->and(config('vendorsync.vendors.BR.name'))->toBe('Blackrock')
            ->and(config('vendorsync.vendors.BR.markup'))->toBeNull()
            ->and(config('vendorsync.vendors.BR.stock_buffer'))->toBe(1);
    });
});
