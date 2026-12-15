<?php

declare(strict_types=1);

use App\Domain\VendorSync\Blackrock\BlackrockPage;
use App\Domain\VendorSync\Images\ProductSheetSync;
use App\Domain\VendorSync\Models\VendorProduct;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\VendorSync;

require_once __DIR__.'/../../Support/blackrock-files.php';

/*
 * The Blackrock specification PDF (`vendorsync:product-sheets BR`) and the product video link. Both come from the product's
 * website page in the snapshot; the PDF is downloaded and stored on the product, the video is only linked (docs/vendorsync.md).
 */

beforeEach(function (): void {
    VendorSync::boot();
});

/**
 * Imports the Carson trainer with its saved page (the fixture page, or `$page`'s changes to it).
 *
 * @param  array<string, mixed>  $page
 */
function brImportCarson(array $page = []): VendorProduct
{
    $directory = brFolder();
    brFiles($directory, [
        'Composite (metal-free) Safety Footwear',
        brPriceRow(['Description' => 'Carson Composite Trainer - Size 02 (Euro 35)', 'Product code' => 'CF1002']),
        brPriceRow(['Description' => 'Carson Composite Trainer - Size 03 (Euro 36)', 'Product code' => 'CF1003']),
    ], [brStockRow()]);

    $snapshot = array_replace(
        BlackrockPage::parse((string) file_get_contents(VendorSync::fixture('Blackrock/pages/carson-composite-safety-trainer.html')), 'https://blackrockworkwear.com/product/carson-composite-safety-trainer'),
        $page,
    );

    File::ensureDirectoryExists($directory.DIRECTORY_SEPARATOR.'web');
    file_put_contents($directory.DIRECTORY_SEPARATOR.'web'.DIRECTORY_SEPARATOR.'carson-composite-safety-trainer.json', json_encode($snapshot));

    VendorSync::import('BR');

    return VendorProduct::query()->where('vendor_product_id', 'carson-composite-trainer')->sole();
}

function brAnswerPdfs(string $body = "%PDF-1.4\n% spec\n%%EOF\n"): void
{
    Http::fake([
        'blackrockworkwear.com/*' => fn (Request $request) => str_ends_with($request->url(), '.pdf')
            ? Http::response($body, 200, ['Content-Type' => 'application/pdf'])
            : Http::response('', 404),
    ]);
}

it('stores the page\'s specification PDF as the product\'s English product sheet, for every colour', function (): void {
    $link = brImportCarson();
    brAnswerPdfs();

    $result = app(ProductSheetSync::class)->sync($link);
    $sheets = $link->product->getMedia('documents');

    expect($result->downloaded)->toBe(1)
        ->and($result->failed)->toBe([])
        ->and($sheets)->toHaveCount(1)
        ->and($sheets->first()->getCustomProperty('type'))->toBe('product_sheet')
        ->and($sheets->first()->getCustomProperty('language'))->toBe('en')
        ->and($sheets->first()->getCustomProperty('colour'))->toBeNull()
        ->and($sheets->first()->getCustomProperty('source_url'))->toStartWith('https://blackrockworkwear.com/storage/app/uploads/public/')
        ->and($sheets->first()->getCustomProperty('sha256'))->toHaveLength(64)
        ->and($sheets->first()->mime_type)->toBe('application/pdf');
});

it('does not download a sheet it already holds, and replaces it on refresh only when the file changed', function (): void {
    $link = brImportCarson();
    brAnswerPdfs();
    $sync = app(ProductSheetSync::class);
    $sync->sync($link);

    $again = $sync->sync($link);
    $unchanged = $sync->sync($link, refresh: true);

    brAnswerPdfs("%PDF-1.4\n% a new edition\n%%EOF\n");
    $changed = $sync->sync($link, refresh: true);

    expect($again->downloaded)->toBe(0)->and($again->kept)->toBe(1)
        ->and($unchanged->downloaded)->toBe(0)->and($unchanged->kept)->toBe(1)
        ->and($changed->downloaded)->toBe(1)
        ->and($link->product->getMedia('documents'))->toHaveCount(1);
});

it('removes the sheet when the page no longer offers one, but leaves a sheet added by hand', function (): void {
    $link = brImportCarson();
    brAnswerPdfs();
    $sync = app(ProductSheetSync::class);
    $sync->sync($link);

    $link->product->addMediaFromString("%PDF-1.4\n% by hand\n%%EOF\n")->usingFileName('by-hand.pdf')
        ->withCustomProperties(['type' => 'product_sheet', 'language' => 'en'])
        ->toMediaCollection('documents');

    $link = brImportCarson(['spec_url' => null]);
    $result = $sync->sync($link);

    expect($result->removed)->toBe(1)
        ->and($link->product->getMedia('documents'))->toHaveCount(1)
        ->and($link->product->getMedia('documents')->first()->file_name)->toBe('by-hand.pdf');
});

it('keeps a body that is not a PDF out of the product and reports it', function (): void {
    $link = brImportCarson();
    brAnswerPdfs('<html>not found</html>');

    $result = app(ProductSheetSync::class)->sync($link);

    expect($result->downloaded)->toBe(0)->and($result->failed)->toHaveCount(1)
        ->and($link->product->getMedia('documents'))->toHaveCount(0);
});

it('stores nothing for a product with no specification PDF', function (): void {
    $link = brImportCarson(['spec_url' => null]);
    brAnswerPdfs();

    $result = app(ProductSheetSync::class)->sync($link);

    expect($result->downloaded)->toBe(0)->and($result->failed)->toBe([])
        ->and($link->product->getMedia('documents'))->toHaveCount(0);
});

it('runs from the command for Blackrock', function (): void {
    brImportCarson();
    brAnswerPdfs();

    $this->artisan('vendorsync:product-sheets', ['vendor' => 'BR'])
        ->expectsOutputToContain('BR: 1 products, 1 product sheets downloaded')
        ->assertSuccessful();
});

it('links the product video and does not copy it', function (): void {
    $link = brImportCarson();

    expect($link->product->attr('video_url'))->toBe('https://blackrockworkwear.com/storage/app/uploads/public/601/816/276/601816276de5f527007961.mp4')
        ->and($link->product->getMedia('videos'))->toHaveCount(0);
});

it('leaves the video link empty when the page has none, or has a link that is not an MP4 or WebM file', function (): void {
    expect(brImportCarson(['video' => null])->product->attr('video_url'))->toBe('');

    expect(brImportCarson(['video' => 'https://blackrockworkwear.com/watch?v=1'])->product->attr('video_url'))->toBe('');
});
