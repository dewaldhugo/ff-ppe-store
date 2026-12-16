<?php

declare(strict_types=1);

use App\Domain\VendorSync\Blackrock\BlackrockSource;
use App\Domain\VendorSync\Data\RawRecord;
use Illuminate\Support\Facades\File;
use Tests\Support\VendorSync;

/*
 * Helpers for the Blackrock tests: the two Rodo files (price list .xlsx and stock report .csv) written from synthetic rows
 * modelled on the real files, into a folder the source reads. Loaded with require_once by every test file that needs them. The
 * real files are never a test fixture.
 */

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
    config()->set('vendorsync.blackrock.rodo.path', $directory.DIRECTORY_SEPARATOR.'rodo');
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
