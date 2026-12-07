<?php

declare(strict_types=1);

use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use App\Domain\VendorSync\Stanley\StanleySource;
use App\Domain\VendorSync\Support\XlsxReader;
use Illuminate\Support\Facades\File;
use Lunar\Models\ProductVariant;
use Tests\Support\VendorSync;

/*
 * The Stanley source and its use of the (now multi-sheet) Excel reader. The workbook is written by the tests, from synthetic
 * rows modelled on the two real sheets (PriceList, BarCodes); the real workbook is never a test fixture (docs/vendorsync.md,
 * Stanley).
 */

beforeEach(function (): void {
    VendorSync::boot();
});

const ST_PRICE_LIST_HEADER = ['Image', 'Product Code', 'Product', 'Safety Rating', 'STANLEY Catalogue Page', 'Status', 'UK Wholesale Cost'];

const ST_BAR_CODES_HEADER = ['Image', 'EAN-13 Barcode', 'Item Code', 'Item'];

/**
 * A `PriceList` row, as a list in header order.
 *
 * @param  array<string, string|int|float|null>  $set
 * @return list<string|int|float|null>
 */
function stPriceRow(array $set = []): array
{
    $row = [
        'Image' => '#VALUE!',
        'Product Code' => 'STA20087-179',
        'Product' => 'Stanley Michigan S7 Stone',
        'Safety Rating' => 'S7 FO HRO LG SC SR',
        'UK Wholesale Cost' => 45.49,
        ...$set,
    ];

    return array_map(fn (string $name): string|int|float|null => $row[$name] ?? null, ST_PRICE_LIST_HEADER);
}

/**
 * A `BarCodes` row, as a list in header order.
 *
 * @param  array<string, string|int|float|null>  $set
 * @return list<string|int|float|null>
 */
function stBarRow(array $set = []): array
{
    $row = [
        'EAN-13 Barcode' => '5061060829135',
        'Item Code' => 'STA20087-179-7',
        'Item' => 'Stanley Michigan Stone 7',
        ...$set,
    ];

    return array_map(fn (string $name): string|int|float|null => $row[$name] ?? null, ST_BAR_CODES_HEADER);
}

function stColumnLetters(int $index): string
{
    $letters = '';

    for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
        $letters = chr(65 + ($number - 1) % 26).$letters;
    }

    return $letters;
}

/**
 * The `<row>` elements of one sheet, pooling string values into `$shared` so a workbook can share one strings part across
 * several sheets.
 *
 * @param  list<list<string|int|float|null>>  $rows
 * @param  list<string>  $shared
 */
function stSheetBody(array $rows, array &$shared): string
{
    $xml = '';

    foreach ($rows as $rowIndex => $cells) {
        $number = $rowIndex + 1;

        if ($cells === []) {
            $xml .= '<row r="'.$number.'"/>';

            continue;
        }

        $xml .= '<row r="'.$number.'">';

        foreach ($cells as $index => $value) {
            if ($value === null) {
                continue;
            }

            $reference = stColumnLetters($index).$number;

            if (is_string($value)) {
                $shared[] = $value;
                $xml .= '<c r="'.$reference.'" t="s"><v>'.(count($shared) - 1).'</v></c>';
            } else {
                $xml .= '<c r="'.$reference.'"><v>'.$value.'</v></c>';
            }
        }

        $xml .= '</row>';
    }

    return $xml;
}

/**
 * A minimal multi-sheet .xlsx, one part per entry of `$sheets` (name => rows), a single shared strings part covering all of
 * them, named exactly as the real Stanley workbook's sheets are (`PriceList`, `BarCodes`).
 *
 * @param  array<string, list<list<string|int|float|null>>>  $sheets
 */
function stWriteXlsx(string $path, array $sheets): string
{
    $shared = [];
    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $relationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $xmlDecl = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    $sheetTags = '';
    $relTags = '';
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', $xmlDecl.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');

    $index = 0;

    foreach ($sheets as $name => $rows) {
        $index++;
        $sheetTags .= '<sheet name="'.htmlspecialchars($name, ENT_XML1).'" sheetId="'.$index.'" r:id="rId'.$index.'"/>';
        $relTags .= '<Relationship Id="rId'.$index.'" Type="'.$relationships.'/worksheet" Target="worksheets/sheet'.$index.'.xml"/>';
        $zip->addFromString('xl/worksheets/sheet'.$index.'.xml', $xmlDecl.'<worksheet xmlns="'.$main.'"><sheetData>'.stSheetBody($rows, $shared).'</sheetData></worksheet>');
    }

    $zip->addFromString('xl/workbook.xml', $xmlDecl.'<workbook xmlns="'.$main.'" xmlns:r="'.$relationships.'"><sheets>'.$sheetTags.'</sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', $xmlDecl.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relTags.'</Relationships>');

    $strings = implode('', array_map(fn (string $text): string => '<si><t xml:space="preserve">'.htmlspecialchars($text, ENT_XML1).'</t></si>', $shared));
    $zip->addFromString('xl/sharedStrings.xml', $xmlDecl.'<sst xmlns="'.$main.'" count="'.count($shared).'" uniqueCount="'.count($shared).'">'.$strings.'</sst>');
    $zip->close();

    return $path;
}

/**
 * The one workbook, written into the incoming folder.
 *
 * @param  list<list<string|int|float|null>>  $priceList
 * @param  list<list<string|int|float|null>>  $barCodes
 */
function stWorkbook(array $priceList, array $barCodes, string $directory, string $name = 'Stanley Workwear UK Stock Line.xlsx'): string
{
    return stWriteXlsx($directory.DIRECTORY_SEPARATOR.$name, [
        'PriceList' => [ST_PRICE_LIST_HEADER, ...$priceList],
        'BarCodes' => [ST_BAR_CODES_HEADER, ...$barCodes],
    ]);
}

/**
 * The folder the source reads, emptied, and set as the incoming path.
 */
function stFolder(): string
{
    $directory = VendorSync::path('stanley');
    File::deleteDirectory($directory);
    File::ensureDirectoryExists($directory);
    config()->set('vendorsync.stanley.incoming_path', $directory);
    config()->set('vendorsync.stanley.max_age_hours', 0);

    return $directory;
}

/**
 * @return list<RawRecord>
 */
function stRecords(): array
{
    $batch = (new StanleySource(config('vendorsync.stanley')))->fetch();

    return iterator_to_array($batch->records, false);
}

describe('the Excel reader, reading a named sheet', function (): void {
    it('reads the sheet asked for from a workbook with several sheets', function (): void {
        $path = stWriteXlsx(VendorSync::path('two-sheets.xlsx'), [
            'PriceList' => [['A'], ['first']],
            'BarCodes' => [['B'], ['second']],
        ]);

        expect(iterator_to_array((new XlsxReader($path, 'BarCodes'))->rows()))->toBe([1 => [1 => 'B'], 2 => [1 => 'second']])
            ->and(iterator_to_array((new XlsxReader($path, 'PriceList'))->rows()))->toBe([1 => [1 => 'A'], 2 => [1 => 'first']]);
    });

    it('still defaults to the first sheet when no name is given', function (): void {
        $path = stWriteXlsx(VendorSync::path('default.xlsx'), ['PriceList' => [['only']]]);

        expect(iterator_to_array((new XlsxReader($path))->rows()))->toBe([1 => [1 => 'only']]);
    });

    it('refuses a workbook with no sheet of the name asked for', function (): void {
        $path = stWriteXlsx(VendorSync::path('no-match.xlsx'), ['PriceList' => [['A']]]);

        expect(fn () => iterator_to_array((new XlsxReader($path, 'BarCodes'))->rows()))
            ->toThrow(SourceAborted::class, "has no worksheet named 'BarCodes'");
    });
});

describe('the Stanley source', function (): void {
    it('groups PriceList rows by style, each colour with its sizes and EANs from BarCodes', function (): void {
        $directory = stFolder();
        stWorkbook(
            [stPriceRow(), stPriceRow(['Product Code' => 'STA20087-101', 'Product' => 'Stanley Michigan S7 Black'])],
            [
                stBarRow(),
                stBarRow(['Item Code' => 'STA20087-179-8', 'Item' => 'Stanley Michigan Stone 8', 'EAN-13 Barcode' => '5061060829142']),
                stBarRow(['Item Code' => 'STA20087-101-7', 'Item' => 'Stanley Michigan Black 7', 'EAN-13 Barcode' => '5061060829074']),
            ],
            $directory,
        );

        $records = stRecords();

        expect($records)->toHaveCount(1)
            ->and($records[0]->externalId)->toBe('STA20087')
            ->and($records[0]->name)->toBe('Stanley Michigan S7 Stone')
            ->and($records[0]->payload['colours'])->toHaveCount(2);

        $stone = $records[0]->payload['colours'][0];
        $black = $records[0]->payload['colours'][1];

        expect($stone['colourCode'])->toBe('179')
            ->and($stone['cost'])->toBe('45.49')
            ->and($stone['safetyRating'])->toBe('S7 FO HRO LG SC SR')
            ->and($stone['sizes'])->toHaveCount(2)
            ->and($stone['sizes'][0])->toBe(['code' => 'STA20087-179-7', 'size' => '7', 'ean' => '5061060829135'])
            ->and($stone['sizes'][1]['size'])->toBe('8')
            ->and($black['colourCode'])->toBe('101')
            ->and($black['sizes'][0]['ean'])->toBe('5061060829074');
    });

    it('keeps a 2-part item code with no size segment, as a single One Size row with its EAN', function (): void {
        $directory = stFolder();
        stWorkbook(
            [stPriceRow(['Product Code' => 'STW40009-001', 'Product' => 'Stanley Internal Knee Pads Black', 'Safety Rating' => null, 'UK Wholesale Cost' => 4.68])],
            [stBarRow(['Item Code' => 'STW40009-001', 'Item' => 'Stanley Internal Knee Pads Black', 'EAN-13 Barcode' => '5055160053880'])],
            $directory,
        );

        $colour = stRecords()[0]->payload['colours'][0];

        expect($colour['sizes'])->toBe([['code' => 'STW40009-001', 'size' => null, 'ean' => '5055160053880']]);
    });

    it('splits a waist and leg size pair as the size word, not just the last digits', function (): void {
        $directory = stFolder();
        stWorkbook(
            [stPriceRow(['Product Code' => 'STW40008-001', 'Product' => 'Huntsville Trousers Black', 'Safety Rating' => null, 'UK Wholesale Cost' => 14.58])],
            [stBarRow(['Item Code' => 'STW40008-001-3029', 'Item' => 'Huntsville Trousers Black 30/29', 'EAN-13 Barcode' => '5055160074007'])],
            $directory,
        );

        expect(stRecords()[0]->payload['colours'][0]['sizes'][0]['size'])->toBe('30/29');
    });

    it('reads the newest .xlsx in the folder and ignores an Excel lock file', function (): void {
        $directory = stFolder();
        stWorkbook([stPriceRow()], [stBarRow()], $directory, 'old.xlsx');
        touch($directory.DIRECTORY_SEPARATOR.'old.xlsx', time() - 86400);
        stWorkbook(
            [stPriceRow(['Product Code' => 'STA20087-104', 'Product' => 'Stanley Michigan S7 Brown'])],
            [stBarRow(['Item Code' => 'STA20087-104-7', 'Item' => 'Stanley Michigan Brown 7'])],
            $directory,
            'new.xlsx',
        );
        file_put_contents($directory.DIRECTORY_SEPARATOR.'~$new.xlsx', 'lock');

        expect(stRecords()[0]->payload['colours'][0]['colourCode'])->toBe('104');
    });

    it('reads the file it is given, wherever it is', function (): void {
        $other = VendorSync::path('elsewhere');
        File::ensureDirectoryExists($other);
        $path = stWorkbook([stPriceRow()], [stBarRow()], $other, 'anywhere.xlsx');

        $records = iterator_to_array((new StanleySource(config('vendorsync.stanley'), $path))->fetch()->records, false);

        expect($records)->toHaveCount(1);
    });

    it('aborts when the incoming folder has no workbook', function (): void {
        stFolder();

        expect(fn () => stRecords())->toThrow(SourceAborted::class, 'No Stanley price list');
    });

    it('aborts when PriceList is missing a required column', function (): void {
        $directory = stFolder();
        $header = array_values(array_diff(ST_PRICE_LIST_HEADER, ['UK Wholesale Cost']));
        stWriteXlsx($directory.DIRECTORY_SEPARATOR.'bad.xlsx', [
            'PriceList' => [$header, ['x', 'x', 'x', 'x', 'x']],
            'BarCodes' => [ST_BAR_CODES_HEADER, stBarRow()],
        ]);

        expect(fn () => stRecords())->toThrow(SourceAborted::class, "'PriceList' sheet does not have the expected columns");
    });

    it('aborts on a stale or future-dated workbook when an age is set, and not when it is not', function (): void {
        $directory = stFolder();
        stWorkbook([stPriceRow()], [stBarRow()], $directory);

        touch($directory.DIRECTORY_SEPARATOR.'Stanley Workwear UK Stock Line.xlsx', time() - 72 * 3600);
        expect(stRecords())->toHaveCount(1);

        config()->set('vendorsync.stanley.max_age_hours', 48);
        expect(fn () => stRecords())->toThrow(SourceAborted::class, 'Stale Stanley price list');

        touch($directory.DIRECTORY_SEPARATOR.'Stanley Workwear UK Stock Line.xlsx', time() + 3 * 3600);
        expect(fn () => stRecords())->toThrow(SourceAborted::class, 'dated in the future');
    });

    it('leaves the workbook where it is after a run', function (): void {
        $directory = stFolder();
        $path = stWorkbook([stPriceRow()], [stBarRow()], $directory);

        $source = new StanleySource(config('vendorsync.stanley'));
        iterator_to_array($source->fetch()->records);
        $source->completed();

        expect(File::exists($path))->toBeTrue();
    });

    it('is the source that vendor code ST resolves to', function (): void {
        expect(app('vendorsync.source.ST'))->toBeInstanceOf(StanleySource::class);
    });
});

describe('importing Stanley', function (): void {
    it('creates the product, variants, price and placeholder stock, draft for its image', function (): void {
        $directory = stFolder();
        stWorkbook(
            [stPriceRow(['Product Code' => 'STW40009-001', 'Product' => 'Stanley Internal Knee Pads Black', 'Safety Rating' => null, 'UK Wholesale Cost' => 4.68])],
            [stBarRow(['Item Code' => 'STW40009-001', 'Item' => 'Stanley Internal Knee Pads Black', 'EAN-13 Barcode' => '5055160053880'])],
            $directory,
        );

        $report = VendorSync::import('ST');

        expect($report->status)->toBe('succeeded')
            ->and($report->created)->toBe(1);

        // 4.68 x the default markup of 1.5.
        $variant = ProductVariant::query()->where('sku', 'ST-STW40009-001')->sole();

        expect($variant->prices->sole()->getRawOriginal('price'))->toBe(702)
            ->and((int) $variant->stock)->toBe(10);

        // A new product waits for its picture, like every other vendor's.
        expect(VendorSync::product('ST', 'STW40009')->status)->toBe('draft');
    });

    it('imports nothing on a dry run', function (): void {
        $directory = stFolder();
        stWorkbook([stPriceRow()], [stBarRow()], $directory);

        $report = VendorSync::import('ST', dryRun: true);

        expect($report->status)->toBe('succeeded')
            ->and(ProductVariant::query()->where('sku', 'ST-STA20087-179-7')->exists())->toBeFalse();
    });
});
