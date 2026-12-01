<?php

declare(strict_types=1);

use App\Domain\VendorSync\Import\CatalogueImporter;
use App\Domain\VendorSync\Import\RunRecorder;
use App\Domain\VendorSync\Models\SyncRun;
use App\Domain\VendorSync\Models\VendorProduct;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Lunar\Models\Product;
use Tests\Support\VendorSync;

/*
 * `vendorsync:catalogue {vendor} --limit=N` reads only the first N records of the source, as a test. It must never make the
 * products it did not reach look missing from the feed, trip the safety threshold, become the baseline of a later run's
 * threshold, or archive the file it only partly read.
 */

beforeEach(function (): void {
    VendorSync::boot();
    VendorSync::fakeHttp();

    // The fixture export was created on 11/11/2026 at 06:05.
    Carbon::setTestNow(Carbon::parse('2026-11-11 07:20:00', 'Europe/London'));
});

function limitedRun(int $limit, bool $dryRun = false): mixed
{
    return app(CatalogueImporter::class)->run('FS', $dryRun, limit: $limit);
}

it('reads only the first records of the source', function (): void {
    VendorSync::footsureFile();

    $report = limitedRun(2);

    expect($report->status)->toBe('succeeded')
        ->and($report->seen)->toBe(2)
        ->and(Product::query()->count())->toBeGreaterThan(0)->toBeLessThanOrEqual(2);
});

it('reads only the first records on a dry run too, and writes nothing', function (): void {
    VendorSync::footsureFile();

    $report = limitedRun(2, dryRun: true);

    expect($report->seen)->toBe(2)
        ->and($report->created)->toBeGreaterThan(0)
        ->and(Product::query()->count())->toBe(0);
});

it('reads everything when the limit is larger than the source', function (): void {
    VendorSync::footsureFile();

    $everything = app(CatalogueImporter::class)->run('FS', dryRun: true);
    $limited = limitedRun(100000, dryRun: true);

    expect($limited->seen)->toBe($everything->seen)
        ->and($limited->seen)->toBeGreaterThan(2);
});

it('does not treat the products it did not reach as missing from the feed', function (): void {
    VendorSync::footsureFile();
    $first = VendorSync::import('FS');
    VendorSync::footsureFile();

    // Two test runs, each of which would have counted every other product as missed if it were a full run.
    limitedRun(1);
    VendorSync::footsureFile();
    $report = limitedRun(1);

    expect($first->status)->toBe('succeeded')
        ->and($report->status)->toBe('succeeded')
        ->and($report->drafted)->toBe(0)
        ->and(VendorProduct::query()->where('missed_runs', '>', 0)->count())->toBe(0);
});

it('is not held to the safety threshold', function (): void {
    VendorSync::footsureFile();
    VendorSync::import('FS');
    VendorSync::footsureFile();

    // One record is far below 70% of the previous run's products, which would abort a full run.
    expect(limitedRun(1)->status)->toBe('succeeded');
});

it('is not the baseline of the next run', function (): void {
    VendorSync::footsureFile();
    $full = VendorSync::import('FS');
    VendorSync::footsureFile();
    limitedRun(1);

    $recorder = app(RunRecorder::class);
    $baseline = $recorder->lastSuccessful($recorder->vendor('FS'), 'catalogue');

    expect($baseline->seen)->toBe($full->seen)
        ->and($baseline->seen)->toBeGreaterThan(1);
});

it('records the limit in the run it keeps', function (): void {
    VendorSync::footsureFile();
    limitedRun(2);

    expect(SyncRun::query()->where('type', 'catalogue')->latest('id')->first()->stats['limit'])->toBe(2);
});

it('records no limit on a normal run', function (): void {
    VendorSync::footsureFile();
    VendorSync::import('FS');

    expect(SyncRun::query()->where('type', 'catalogue')->latest('id')->first()->stats)->not->toHaveKey('limit');
});

it('leaves the file where it is, because it did not process all of it', function (): void {
    $file = VendorSync::footsureFile();

    limitedRun(2);

    expect(File::exists($file))->toBeTrue();

    // A full run archives it, as before.
    VendorSync::import('FS');

    expect(File::exists($file))->toBeFalse();
});

describe('the command option', function (): void {
    it('refuses a limit that is not a whole number of 1 or more', function (string $limit): void {
        VendorSync::footsureFile();

        $this->artisan('vendorsync:catalogue', ['vendor' => 'FS', '--limit' => $limit, '--dry-run' => true])
            ->expectsOutputToContain('--limit needs a whole number of 1 or more')
            ->assertFailed();
    })->with(['0', '-5', 'abc', '2.5', '']);

    it('runs a test run and says so', function (): void {
        VendorSync::footsureFile();

        $this->artisan('vendorsync:catalogue', ['vendor' => 'FS', '--limit' => '2', '--dry-run' => true])
            ->expectsOutputToContain('TEST RUN: only the first 2 records of the source are read')
            ->assertSuccessful();
    });

    it('says nothing about a test run when there is no limit', function (): void {
        VendorSync::footsureFile();

        $this->artisan('vendorsync:catalogue', ['vendor' => 'FS', '--dry-run' => true])
            ->doesntExpectOutputToContain('TEST RUN')
            ->assertSuccessful();
    });
});
