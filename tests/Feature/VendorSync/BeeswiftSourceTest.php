<?php

declare(strict_types=1);

use App\Domain\Catalogue\Keys\CatalogueKeys;
use App\Domain\Catalogue\Keys\KeyType;
use App\Domain\VendorSync\Beeswift\BeeswiftColumns;
use App\Domain\VendorSync\Beeswift\BeeswiftSource;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use App\Domain\VendorSync\Models\VendorOffer;
use App\Domain\VendorSync\Support\XlsxReader;
use Illuminate\Support\Facades\File;
use Lunar\Models\ProductVariant;
use Tests\Support\VendorSync;

/*
 * The Beeswift source and the Excel reader. The files are written by the tests, from synthetic rows modelled on the two real
 * files; nothing reads the real files or the network.
 */

beforeEach(function (): void {
    VendorSync::boot();
    VendorSync::fakeHttp();
});

/** The data file's header, in the vendor's own order. */
const BS_DATA_HEADER = [
    'Item-no', 'Description', 'Product Group', 'Brand', 'Image File', 'Extra Image Files', 'Weight', 'UOM', 'UOM Unit', 'Price',
    'Price Origin', 'Tax Rate', 'Pack Size', 'Carton Size', 'Sales Text', 'Barcode', 'Pricing Group', 'Tariff Code', 'Cust Part',
    'Carton Weight (Kg)', 'Category', 'Sub Category', 'Country of Origin', 'Web Group', 'Web Group Description', 'Web Description',
    'HTML Sales Text', 'Colour', 'Size', 'Outer Carton Length (mm)', 'Outer Carton Width (mm)', 'Outer Carton Height (mm)',
    'Created', 'Discontinuing',
];

/** The stock and price list's header. */
const BS_STOCK_HEADER = ['SKU', 'QTY', 'Uom', 'Price', 'PackSize', 'Curr', 'Description', 'Barcode', 'VatRate', 'CustPart', 'Delivery expected', 'VatPercent'];

/**
 * The folder the source reads, empty, and set as the incoming path.
 */
function bsFolder(): string
{
    $directory = VendorSync::path('beeswift');
    File::deleteDirectory($directory);
    File::ensureDirectoryExists($directory);
    config()->set('vendorsync.beeswift.incoming_path', $directory);
    config()->set('vendorsync.beeswift.max_age_hours', 0);

    return $directory;
}

/**
 * A row of the data file, as a list in header order.
 *
 * @param  array<string, string|int|float|null>  $set
 * @return list<string|int|float|null>
 */
function bsDataRow(array $set = []): array
{
    $row = [
        'Item-no' => 'SFTGRABL46T',
        'Description' => 'STRETCH WORKWEAR GRANADA TROUSER BLACK 46T',
        'Product Group' => 'Poly-Cotton Workwear',
        'Brand' => 'https://www.beeswiftonline.com/Brands/2025_CLICK_Workwear.jpg',
        'Image File' => 'https://www.beeswiftonline.com/Images/SFTGRABL.JPG',
        'Extra Image Files' => 'Extra\\SFTGRABL_1.jpg',
        'Weight' => 0.72799999999999998,
        'UOM' => 'Each',
        'UOM Unit' => 1,
        'Price' => 18.100000000000001,
        'Price Origin' => 'Item',
        'Tax Rate' => 1,
        'Pack Size' => 1,
        'Carton Size' => 20,
        'Sales Text' => '* Stretch fabric* Two pockets',
        'Barcode' => 5030566440441,
        'Pricing Group' => 'SFTGRA',
        'Tariff Code' => 62034311,
        'Carton Weight (Kg)' => 14.56,
        'Category' => 'Workwear',
        'Sub Category' => 'Trousers',
        'Country of Origin' => 'PK',
        'Web Group' => 'SFTGRA',
        'Web Group Description' => 'Beeswift Granada Stretch Ripstop Work Trousers',
        'Web Description' => 'BEESWIFT GRANADA STRETCH RIPSTOP WORK TROUSERS BLACK 46T',
        'HTML Sales Text' => '&#149 Stretch fabric&#149 Two pockets',
        'Colour' => 'Black',
        'Size' => '46T',
        'Outer Carton Length (mm)' => 588,
        'Created' => 45352,
        ...$set,
    ];

    return array_map(fn (string $name): string|int|float|null => $row[$name] ?? null, BS_DATA_HEADER);
}

/**
 * A row of the stock and price list, as a list in header order.
 *
 * @param  array<string, string>  $set
 * @return list<string>
 */
function bsStockRow(array $set = []): array
{
    $row = [
        'SKU' => 'SFTGRABL46T',
        'QTY' => '10',
        'Uom' => '1',
        'Price' => '18.10',
        'PackSize' => '1',
        'Curr' => 'GBP',
        'Description' => 'STRETCH WORKWEAR GRANADA TROUSER BLACK 46T',
        'Barcode' => '5030566440441',
        'VatRate' => '1',
        'CustPart' => '',
        'Delivery expected' => 'Next delivery expected late January 2027',
        'VatPercent' => '20.000',
        ...$set,
    ];

    return array_map(fn (string $name): string => $row[$name], BS_STOCK_HEADER);
}

/**
 * @param  list<list<string>>  $rows
 */
function bsWriteCsv(string $directory, array $rows, ?array $header = null, string $name = 'DFBF641.csv'): string
{
    $path = $directory.DIRECTORY_SEPARATOR.$name;
    $handle = fopen($path, 'w');
    fputcsv($handle, $header ?? BS_STOCK_HEADER, ',', '"', '', "\r\n");

    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '', "\r\n");
    }

    fclose($handle);

    return $path;
}

function bsColumnLetters(int $index): string
{
    $letters = '';

    for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
        $letters = chr(65 + ($number - 1) % 26).$letters;
    }

    return $letters;
}

/**
 * Write a minimal .xlsx: one sheet, text as shared strings, numbers as numbers. A value `['inline', 'text']` is an inline
 * string, `['number', '18.100000000000001']` a number written exactly as given, null leaves the cell out, and an empty list is a
 * blank row.
 *
 * @param  list<list<string|int|float|array{0: string, 1: string}|null>>  $rows
 */
function bsWriteXlsx(string $path, array $rows, bool $omitSharedStrings = false): string
{
    $shared = [];
    $sheet = '';

    foreach ($rows as $rowIndex => $cells) {
        $number = $rowIndex + 1;

        if ($cells === []) {
            $sheet .= '<row r="'.$number.'"/>';

            continue;
        }

        $sheet .= '<row r="'.$number.'">';

        foreach ($cells as $index => $value) {
            if ($value === null) {
                continue;
            }

            $reference = bsColumnLetters($index).$number;

            if (is_array($value) && $value[0] === 'number') {
                $sheet .= '<c r="'.$reference.'"><v>'.$value[1].'</v></c>';
            } elseif (is_array($value)) {
                $sheet .= '<c r="'.$reference.'" t="inlineStr"><is><t>'.htmlspecialchars($value[1], ENT_XML1).'</t></is></c>';
            } elseif (is_string($value)) {
                $shared[] = $value;
                $sheet .= '<c r="'.$reference.'" t="s"><v>'.(count($shared) - 1).'</v></c>';
            } else {
                $sheet .= '<c r="'.$reference.'"><v>'.$value.'</v></c>';
            }
        }

        $sheet .= '</row>';
    }

    $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    $relationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', $xml.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
    $zip->addFromString('xl/workbook.xml', $xml.'<workbook xmlns="'.$main.'" xmlns:r="'.$relationships.'"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId7"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels', $xml.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId7" Type="'.$relationships.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');

    if (! $omitSharedStrings) {
        $strings = implode('', array_map(fn (string $text): string => '<si><t xml:space="preserve">'.htmlspecialchars($text, ENT_XML1).'</t></si>', $shared));
        $zip->addFromString('xl/sharedStrings.xml', $xml.'<sst xmlns="'.$main.'" count="'.count($shared).'" uniqueCount="'.count($shared).'">'.$strings.'</sst>');
    }

    $zip->addFromString('xl/worksheets/sheet1.xml', $xml.'<worksheet xmlns="'.$main.'"><sheetData>'.$sheet.'</sheetData></worksheet>');
    $zip->close();

    return $path;
}

/**
 * Both files, written into the incoming folder.
 *
 * @param  list<list<string|int|float|null>>  $data  Data file rows after the header.
 * @param  list<list<string>>  $stock  Stock list rows.
 */
function bsFiles(string $directory, array $data, array $stock): void
{
    bsWriteXlsx($directory.DIRECTORY_SEPARATOR.'Datafile-BF641(EN).xlsx', [BS_DATA_HEADER, [], ...$data]);
    bsWriteCsv($directory, $stock);
}

/**
 * @return list<RawRecord>
 */
function bsRecords(): array
{
    $batch = (new BeeswiftSource(config('vendorsync.beeswift')))->fetch();

    return iterator_to_array($batch->records, false);
}

describe('the Excel reader', function (): void {
    it('reads text, numbers and inline strings by column, and skips blank rows', function (): void {
        $path = bsWriteXlsx(VendorSync::path('reader.xlsx'), [
            ['Item-no', 'Price', 'Barcode', 'Note'],
            [],
            ['A1', ['number', '18.100000000000001'], 5030566440441, ['inline', 'Tom & Jerry']],
            ['B2', null, ['number', '0.72799999999999998'], 'Women’s fit <b>'],
            [null, null, null, null],
        ]);

        $rows = iterator_to_array((new XlsxReader($path))->rows());

        expect($rows)->toBe([
            1 => [1 => 'Item-no', 2 => 'Price', 3 => 'Barcode', 4 => 'Note'],
            3 => [1 => 'A1', 2 => '18.1', 3 => '5030566440441', 4 => 'Tom & Jerry'],
            4 => [1 => 'B2', 3 => '0.728', 4 => 'Women’s fit <b>'],
        ]);
    });

    it('keeps the column of a cell after a gap', function (): void {
        $path = bsWriteXlsx(VendorSync::path('gap.xlsx'), [['a', null, 'c', null, 'e']]);

        expect(iterator_to_array((new XlsxReader($path))->rows()))->toBe([1 => [1 => 'a', 3 => 'c', 5 => 'e']]);
    });

    it('reads a workbook with no shared strings part', function (): void {
        $path = bsWriteXlsx(VendorSync::path('plain.xlsx'), [[['inline', 'x'], 5]], omitSharedStrings: true);

        expect(iterator_to_array((new XlsxReader($path))->rows()))->toBe([1 => [1 => 'x', 2 => '5']]);
    });

    it('refuses a file that is not a workbook', function (): void {
        File::ensureDirectoryExists(VendorSync::path(''));
        $path = VendorSync::path('not-a-workbook.xlsx');
        file_put_contents($path, 'this is not a zip file');

        expect(fn () => iterator_to_array((new XlsxReader($path))->rows()))->toThrow(SourceAborted::class, 'could not be opened as a workbook');
    });

    it('refuses a file that is not there', function (): void {
        expect(fn () => iterator_to_array((new XlsxReader(VendorSync::path('missing.xlsx')))->rows()))->toThrow(SourceAborted::class);
    });
});

describe('the Beeswift source', function (): void {
    it('puts the rows of a group, each with its stock row, in the record', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [
            bsDataRow(),
            bsDataRow(['Item-no' => 'SFTGRAN44S', 'Colour' => 'Navy Blue', 'Size' => '44S']),
            bsDataRow(['Item-no' => 'HYD001', 'Web Group' => 'HYD', 'Web Group Description' => 'Hydrowear Jacket', 'Category' => 'Weather Proof', 'Sub Category' => 'Jackets']),
        ], [
            bsStockRow(['SKU' => 'SFTGRABL46T', 'QTY' => '12']),
            bsStockRow(['SKU' => 'SFTGRAN44S', 'QTY' => '3']),
        ]);

        $records = bsRecords();
        $group = $records[0];

        expect($records)->toHaveCount(2)
            ->and($group->externalId)->toBe('SFTGRA')
            ->and($group->name)->toBe('Beeswift Granada Stretch Ripstop Work Trousers')
            ->and($group->outOfScope)->toBeNull()
            ->and($group->payload['rows'])->toHaveCount(2);

        $row = $group->payload['rows'][0];

        // Text trimmed, numbers without binary noise, the columns the mapper does not use dropped, the stock row beside it.
        expect($row['Item-no'])->toBe('SFTGRABL46T')
            ->and($row['Price'])->toBe('18.1')
            ->and($row['Weight'])->toBe('0.728')
            ->and($row['Barcode'])->toBe('5030566440441')
            ->and($row['Tax Rate'])->toBe('1')
            ->and($row['Colour'])->toBe('Black')
            ->and(array_intersect(array_keys($row), ['Carton Size', 'Pricing Group', 'Created', 'Outer Carton Length (mm)']))->toBe([])
            ->and($row['Stock'])->toEqual([
                'QTY' => '12', 'Uom' => '1', 'Price' => '18.10', 'PackSize' => '1', 'Barcode' => '5030566440441', 'VatPercent' => '20.000',
                'Description' => 'STRETCH WORKWEAR GRANADA TROUSER BLACK 46T',
            ])
            ->and($group->payload['rows'][1]['Stock']['QTY'])->toBe('3')
            // The other group's SKU is not on the stock list.
            ->and($records[1]->payload['rows'][0]['Stock'])->toBeNull();
    });

    it('marks an item not on the web shop and an item with no data as out of scope, and counts them', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [
            bsDataRow(),
            bsDataRow(['Item-no' => 'CM1001', 'Web Group' => null, 'Category' => null, 'Sub Category' => null, 'Colour' => null, 'Size' => null]),
        ], [
            bsStockRow(),
            bsStockRow(['SKU' => 'CM1001']),
            bsStockRow(['SKU' => '1015161']),
        ]);

        $batch = (new BeeswiftSource(config('vendorsync.beeswift')))->fetch();
        $records = iterator_to_array($batch->records, false);

        expect($batch->total)->toBe(3)
            ->and(array_map(fn (RawRecord $record): array => [$record->externalId, $record->outOfScope], $records))->toBe([
                ['SFTGRA', null],
                ['CM1001', 'not_on_web'],
                ['1015161', 'not_in_data_file'],
            ]);
    });

    it('reports a SKU listed twice in the data file and uses the first row', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [bsDataRow(), bsDataRow(['Colour' => 'Red'])], [bsStockRow()]);

        $records = bsRecords();

        expect($records)->toHaveCount(2)
            ->and($records[0]->payload['rows'])->toHaveCount(1)
            ->and($records[0]->payload['rows'][0]['Colour'])->toBe('Black')
            ->and($records[1]->error)->toContain('listed more than once');
    });

    it('drops the price of a stock row that is not in pounds and reports it', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [bsDataRow()], [bsStockRow(['Curr' => 'EUR', 'Price' => '20.00'])]);

        $records = bsRecords();

        expect($records[0]->payload['rows'][0]['Stock']['Price'])->toBe('')
            ->and($records[1]->error)->toContain('currency other than GBP');
    });

    it('reads the newest file of each kind and ignores the lock file Excel leaves', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [bsDataRow()], [bsStockRow(['QTY' => '1'])]);
        // An older stock list and an Excel lock file beside the workbook.
        $old = bsWriteCsv($directory, [bsStockRow(['QTY' => '99'])], name: 'DFBF461.csv');
        touch($old, time() - 86400);
        file_put_contents($directory.DIRECTORY_SEPARATOR.'~$Datafile-BF641(EN).xlsx', 'lock');

        expect(bsRecords()[0]->payload['rows'][0]['Stock']['QTY'])->toBe('1');
    });

    it('reads the files it is given, wherever they are', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [bsDataRow()], [bsStockRow()]);
        $other = VendorSync::path('elsewhere');
        File::ensureDirectoryExists($other);
        $csv = bsWriteCsv($other, [bsStockRow(['QTY' => '55'])], name: 'list.csv');
        $xlsx = bsWriteXlsx($other.DIRECTORY_SEPARATOR.'data.xlsx', [BS_DATA_HEADER, bsDataRow()]);

        $records = iterator_to_array((new BeeswiftSource(config('vendorsync.beeswift'), $csv, $xlsx))->fetch()->records, false);

        expect($records[0]->payload['rows'][0]['Stock']['QTY'])->toBe('55');
    });

    it('aborts when a file is missing', function (string $remove, string $message): void {
        $directory = bsFolder();
        bsFiles($directory, [bsDataRow()], [bsStockRow()]);
        File::delete($directory.DIRECTORY_SEPARATOR.$remove);

        expect(fn () => bsRecords())->toThrow(SourceAborted::class, $message);
    })->with([
        'stock list' => ['DFBF641.csv', 'No Beeswift stock and price list (.csv) was found'],
        'data file' => ['Datafile-BF641(EN).xlsx', 'No Beeswift product data file (.xlsx) was found'],
    ]);

    it('aborts when the incoming folder does not exist', function (): void {
        config()->set('vendorsync.beeswift.incoming_path', VendorSync::path('nowhere'));

        expect(fn () => bsRecords())->toThrow(SourceAborted::class, 'was found in');
    });

    it('aborts when the stock list lost a column', function (): void {
        $directory = bsFolder();
        bsWriteXlsx($directory.DIRECTORY_SEPARATOR.'data.xlsx', [BS_DATA_HEADER, bsDataRow()]);
        $header = array_values(array_diff(BS_STOCK_HEADER, ['QTY']));
        bsWriteCsv($directory, [array_fill(0, count($header), 'x')], $header);

        expect(fn () => bsRecords())->toThrow(SourceAborted::class, 'is missing expected columns: QTY');
    });

    it('reads a stock list that has no VatPercent column', function (): void {
        $directory = bsFolder();
        bsWriteXlsx($directory.DIRECTORY_SEPARATOR.'data.xlsx', [BS_DATA_HEADER, bsDataRow()]);
        $header = array_values(array_diff(BS_STOCK_HEADER, ['VatPercent']));
        bsWriteCsv($directory, [array_slice(bsStockRow(), 0, 11)], $header);

        $stock = bsRecords()[0]->payload['rows'][0]['Stock'];

        expect($stock)->not->toHaveKey('VatPercent')
            ->and($stock['Price'])->toBe('18.10');
    });

    it('aborts when the data file lost a column', function (): void {
        $directory = bsFolder();
        $header = array_values(array_diff(BS_DATA_HEADER, ['Web Group']));
        bsWriteXlsx($directory.DIRECTORY_SEPARATOR.'data.xlsx', [$header, array_fill(0, count($header), 'x')]);
        bsWriteCsv($directory, [bsStockRow()]);

        expect(fn () => bsRecords())->toThrow(SourceAborted::class, 'is missing expected columns: Web Group');
    });

    it('aborts on a stock row with the wrong number of columns', function (): void {
        $directory = bsFolder();
        bsWriteXlsx($directory.DIRECTORY_SEPARATOR.'data.xlsx', [BS_DATA_HEADER, bsDataRow()]);
        bsWriteCsv($directory, [array_slice(bsStockRow(), 0, 8)]);

        expect(fn () => bsRecords())->toThrow(SourceAborted::class, 'Row 1 of DFBF641.csv has 8 columns, expected 12');
    });

    it('aborts on files with no data rows', function (): void {
        $directory = bsFolder();
        bsWriteXlsx($directory.DIRECTORY_SEPARATOR.'data.xlsx', [BS_DATA_HEADER, bsDataRow()]);
        bsWriteCsv($directory, []);

        expect(fn () => bsRecords())->toThrow(SourceAborted::class, 'has no data rows');

        $directory = bsFolder();
        bsWriteXlsx($directory.DIRECTORY_SEPARATOR.'data.xlsx', [BS_DATA_HEADER]);
        bsWriteCsv($directory, [bsStockRow()]);

        expect(fn () => bsRecords())->toThrow(SourceAborted::class, 'has no data rows');
    });

    it('aborts on a stale or future file when an age is set, and not when it is not', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [bsDataRow()], [bsStockRow()]);

        touch($directory.DIRECTORY_SEPARATOR.'DFBF641.csv', time() - 72 * 3600);
        expect(bsRecords())->toHaveCount(1);

        config()->set('vendorsync.beeswift.max_age_hours', 48);
        expect(fn () => bsRecords())->toThrow(SourceAborted::class, 'Stale Beeswift stock and price list');

        touch($directory.DIRECTORY_SEPARATOR.'DFBF641.csv', time() + 3 * 3600);
        expect(fn () => bsRecords())->toThrow(SourceAborted::class, 'dated in the future');

        touch($directory.DIRECTORY_SEPARATOR.'DFBF641.csv', time() - 3600);
        touch($directory.DIRECTORY_SEPARATOR.'Datafile-BF641(EN).xlsx', time() - 72 * 3600);
        expect(fn () => bsRecords())->toThrow(SourceAborted::class, 'Stale Beeswift product data file');
    });

    it('leaves the files where they are after a run', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [bsDataRow()], [bsStockRow()]);

        $source = new BeeswiftSource(config('vendorsync.beeswift'));
        iterator_to_array($source->fetch()->records);
        $source->completed();

        expect(File::exists($directory.DIRECTORY_SEPARATOR.'DFBF641.csv'))->toBeTrue()
            ->and(File::exists($directory.DIRECTORY_SEPARATOR.'Datafile-BF641(EN).xlsx'))->toBeTrue();
    });

    it('is the source that vendor code BS resolves to', function (): void {
        expect(app('vendorsync.source.BS'))->toBeInstanceOf(BeeswiftSource::class)
            ->and(BeeswiftColumns::KEPT_DATA)->toContain('Web Group');
    });
});

function bsTaxHandle(ProductVariant $variant): ?string
{
    return CatalogueKeys::handleFor(KeyType::TaxClass, $variant->taxClass);
}

describe('importing Beeswift', function (): void {
    it('creates the products, variants, prices, stock and offers from the two files', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [
            bsDataRow(),
            bsDataRow(['Item-no' => 'SFTGRAN44S', 'Colour' => 'Navy Blue', 'Size' => '44S', 'Barcode' => 5030566440625, 'Image File' => 'https://www.beeswiftonline.com/Images/SFTGRAN.JPG', 'Extra Image Files' => null]),
            bsDataRow([
                'Item-no' => 'JCB806BL06.5',
                'Description' => 'JCB SPARK 2 COMPOSITE MID CUT S3S BLACK 06.5(40)',
                'Web Description' => 'JCB WORKWEAR SPARK 2 COMPOSITE MID CUT SAFETY BOOT BLACK 06.5',
                'Brand' => 'https://www.beeswiftonline.com/Brands/JCB-Workwear.jpg',
                'Sales Text' => '* EN ISO 20345:2022 S3S SRC CI',
                'HTML Sales Text' => null,
                'Category' => 'Footwear',
                'Sub Category' => 'Safety Boots',
                'Web Group' => 'JCB806',
                'Web Group Description' => 'JCB Spark 2 Composite Safety Boot',
                'Tax Rate' => 2,
                'Size' => '6.5',
                'Barcode' => 5052193013935,
            ]),
            bsDataRow(['Item-no' => 'CM1001', 'Web Group' => null, 'Category' => null, 'Sub Category' => null, 'Colour' => null, 'Size' => null]),
        ], [
            bsStockRow(['QTY' => '12']),
            bsStockRow(['SKU' => 'SFTGRAN44S', 'QTY' => '0']),
            bsStockRow(['SKU' => 'JCB806BL06.5', 'QTY' => '4', 'Price' => '33.40', 'VatRate' => '2', 'VatPercent' => '0.000', 'Barcode' => '5052193013935']),
            bsStockRow(['SKU' => 'CM1001']),
        ]);

        $report = VendorSync::import('BS');

        expect($report->status)->toBe('succeeded')
            ->and($report->created)->toBe(2)
            ->and($report->outOfScope)->toBe(1);

        $trousers = VendorSync::product('BS', 'SFTGRA');
        $black = ProductVariant::query()->where('sku', 'BS-SFTGRABL46T')->sole();
        $boot = ProductVariant::query()->where('sku', 'BS-JCB806BL06.5')->sole();

        // 18.10 x 1.5, and the stock list's quantity less the buffer of 1.
        expect($trousers->variants)->toHaveCount(2)
            ->and($black->prices->sole()->getRawOriginal('price'))->toBe(2715)
            ->and((int) $black->stock)->toBe(11)
            ->and(bsTaxHandle($black))->toBe('standard')
            ->and($boot->prices->sole()->getRawOriginal('price'))->toBe(5010)
            ->and((int) $boot->stock)->toBe(3)
            ->and(bsTaxHandle($boot))->toBe('zero-protective');

        $offer = VendorOffer::query()->where('product_variant_id', $black->id)->sole();

        expect($offer->vendor_sku)->toBe('SFTGRABL46T')
            ->and((int) $offer->cost_price)->toBe(1810)
            ->and((int) $offer->stock)->toBe(12);

        // New products wait for their pictures.
        expect($trousers->status)->toBe('draft');
    });

    it('imports nothing on a dry run and counts what it would do', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [bsDataRow()], [bsStockRow()]);

        $report = VendorSync::import('BS', dryRun: true);

        expect($report->status)->toBe('succeeded')
            ->and(ProductVariant::query()->where('sku', 'BS-SFTGRABL46T')->exists())->toBeFalse();
    });

    it('aborts the run when the data file is stale and writes nothing', function (): void {
        $directory = bsFolder();
        bsFiles($directory, [bsDataRow()], [bsStockRow()]);
        touch($directory.DIRECTORY_SEPARATOR.'Datafile-BF641(EN).xlsx', time() - 72 * 3600);
        config()->set('vendorsync.beeswift.max_age_hours', 48);

        $report = VendorSync::import('BS');

        expect($report->status)->toBe('aborted')
            ->and(ProductVariant::query()->where('sku', 'BS-SFTGRABL46T')->exists())->toBeFalse();
    });
});
