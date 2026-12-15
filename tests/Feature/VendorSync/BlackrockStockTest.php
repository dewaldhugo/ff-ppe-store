<?php

declare(strict_types=1);

use App\Domain\VendorSync\Blackrock\BlackrockStockFeed;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use App\Domain\VendorSync\Import\RunReport;
use App\Domain\VendorSync\Import\StockSync;
use Illuminate\Support\Facades\DB;
use Lunar\Models\ProductVariant;
use Tests\Support\VendorSync;

require_once __DIR__.'/../../Support/blackrock-files.php';

/*
 * The daily Blackrock stock report as a stock feed (`vendorsync:stock BR`, docs/vendorsync.md, Blackrock): quantities by SKU from
 * the newest .csv of the incoming folder, without the price list.
 */

beforeEach(function (): void {
    VendorSync::boot();
});

/**
 * Imports the Carson trainer (CF1002 with 1222 in stock, CF1003 not in the stock report) and returns the incoming folder.
 */
function brStockImport(): string
{
    $directory = brFolder();
    brFiles($directory, [
        'Composite (metal-free) Safety Footwear',
        brPriceRow(['Description' => 'Carson Composite Trainer - Size 02 (Euro 35)', 'Product code' => 'CF1002']),
        brPriceRow(['Description' => 'Carson Composite Trainer - Size 03 (Euro 36)', 'Product code' => 'CF1003']),
    ], [brStockRow(['Item No.' => 'CF1002', 'Available Stock' => '1222'])]);

    VendorSync::import('BR');

    return $directory;
}

/** The stock report only, replaced (the price list is left alone), as the daily delivery would. */
function brNewStockReport(string $directory, array $rows): void
{
    $handle = fopen($directory.DIRECTORY_SEPARATOR.'Stock Report.csv', 'wb');
    fputcsv($handle, BR_STOCK_HEADER, ',', '"', '');

    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '');
    }

    fclose($handle);
}

function brVariantStock(string $sku): int
{
    return (int) ProductVariant::query()->where('sku', 'BR-'.$sku)->value('stock');
}

function brOfferStock(string $sku): int
{
    return (int) DB::table('vendor_offers')->where('vendor_sku', $sku)->value('stock');
}

it('is a stock feed of its own, and the feed owns the quantities of variants that exist', function (): void {
    expect(app('vendorsync.stock.BR'))->toBeInstanceOf(BlackrockStockFeed::class)
        ->and(config('vendorsync.vendors.BR.stock_authority'))->toBe('feed');
});

it('gives the report\'s available stock by item number, and 0 for an imported SKU the report no longer lists', function (): void {
    $directory = brStockImport();
    brNewStockReport($directory, [
        brStockRow(['Item No.' => 'CF1003', 'Available Stock' => '1,547']),
        brStockRow(['Item No.' => 'ZZ9999', 'Available Stock' => '5']),
        brStockRow(['Item No.' => 'XX1', 'Description' => 'Another Rodo brand shoe', 'Available Stock' => '99']),
    ]);

    expect(app('vendorsync.stock.BR')->stockBySku())->toEqual(['CF1002' => 0, 'CF1003' => 1547, 'ZZ9999' => 5]);
});

it('updates the variants and offers from the newest report, less the buffer', function (): void {
    $directory = brStockImport();

    expect(brVariantStock('CF1002'))->toBe(1221)->and(brVariantStock('CF1003'))->toBe(0);

    brNewStockReport($directory, [
        brStockRow(['Item No.' => 'CF1002', 'Available Stock' => '50']),
        brStockRow(['Item No.' => 'CF1003', 'Available Stock' => '1']),
    ]);

    $this->artisan('vendorsync:stock', ['vendor' => 'BR'])->assertSuccessful();

    expect(brOfferStock('CF1002'))->toBe(50)->and(brVariantStock('CF1002'))->toBe(49)
        ->and(brOfferStock('CF1003'))->toBe(1)->and(brVariantStock('CF1003'))->toBe(0);
});

it('takes a SKU off the shelf when the report stops listing it', function (): void {
    $directory = brStockImport();
    brNewStockReport($directory, [brStockRow(['Item No.' => 'CF1003', 'Available Stock' => '10'])]);

    $report = app(StockSync::class)->run('BR');

    expect($report->status)->toBe(RunReport::SUCCEEDED)
        ->and(brVariantStock('CF1002'))->toBe(0)->and(brOfferStock('CF1002'))->toBe(0)
        ->and(brVariantStock('CF1003'))->toBe(9);
});

it('refuses a report with no Blackrock rows and leaves the stock as it is', function (): void {
    $directory = brStockImport();
    brNewStockReport($directory, [brStockRow(['Item No.' => 'XX1', 'Description' => 'Another Rodo brand shoe'])]);

    $report = app(StockSync::class)->run('BR');

    expect($report->status)->toBe(RunReport::ABORTED)
        ->and($report->messages[0] ?? '')->toContain('no Blackrock rows')
        ->and(brVariantStock('CF1002'))->toBe(1221);
});

it('refuses a stale report and a report from the future', function (): void {
    $directory = brStockImport();
    config()->set('vendorsync.blackrock.max_age_hours', 24);

    touch($directory.DIRECTORY_SEPARATOR.'Stock Report.csv', time() - 40 * 3600);
    expect(fn () => app('vendorsync.stock.BR')->stockBySku())->toThrow(SourceAborted::class, 'Stale Blackrock stock report');

    touch($directory.DIRECTORY_SEPARATOR.'Stock Report.csv', time() + 3 * 3600);
    expect(fn () => app('vendorsync.stock.BR')->stockBySku())->toThrow(SourceAborted::class, 'dated in the future');
});

it('refuses a report without the expected columns', function (): void {
    $directory = brStockImport();
    file_put_contents($directory.DIRECTORY_SEPARATOR.'Stock Report.csv', "Item No.,Description\nCF1002,Blackrock x\n");

    expect(fn () => app('vendorsync.stock.BR')->stockBySku())->toThrow(SourceAborted::class, 'missing expected columns');
});

it('does not touch the price list, so the feed runs with only the stock report in the folder', function (): void {
    $directory = brStockImport();

    foreach (glob($directory.DIRECTORY_SEPARATOR.'*.xlsx') as $file) {
        unlink($file);
    }

    expect(app('vendorsync.stock.BR')->stockBySku())->toEqual(['CF1002' => 1222, 'CF1003' => 0]);
});
