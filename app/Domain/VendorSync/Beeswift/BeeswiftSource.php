<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Beeswift;

use App\Domain\VendorSync\Contracts\VendorSource;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Data\SourceBatch;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use App\Domain\VendorSync\Support\XlsxReader;
use Carbon\CarbonImmutable;
use Generator;

/**
 * Reads the two Beeswift files from the incoming folder and joins them on the SKU: the stock and price list (CSV) and the
 * product data file (Excel). How the files get to the folder is not this class's business.
 *
 * One raw record per Web Group of the data file, with the rows of every SKU in it and, on each, its stock list row (or null).
 * Two kinds of SKU make no product and come out as records already marked out of scope, so the run report counts them: a SKU
 * the data file lists without a Web Group or a category (`not_on_web`, the vendor does not show it on its web shop) and a SKU
 * the stock list has but the data file does not (`not_in_data_file`, nothing to say what it is).
 *
 * Both files are read whole (about 10,000 rows each), keeping only the columns the mapper uses.
 */
final class BeeswiftSource implements VendorSource
{
    /**
     * @param  array<string, mixed>  $config  The `vendorsync.beeswift` config.
     * @param  string|null  $stockFile  Read this stock and price list instead of the newest .csv in the incoming folder.
     * @param  string|null  $dataFile  Read this product data file instead of the newest .xlsx in the incoming folder.
     */
    public function __construct(
        private readonly array $config,
        private readonly ?string $stockFile = null,
        private readonly ?string $dataFile = null,
    ) {}

    public function fetch(): SourceBatch
    {
        $stockPath = $this->stockFile ?? $this->newest('csv', 'stock and price list');
        $dataPath = $this->dataFile ?? $this->newest('xlsx', 'product data file');

        $this->assertFresh($stockPath, 'stock and price list');
        $this->assertFresh($dataPath, 'product data file');

        [$stock, $nonGbp] = $this->stockRows($stockPath);
        $data = $this->dataRows($dataPath);

        // PHP turns a numeric SKU into an integer array key, so the keys are made strings again.
        $notInData = array_map(strval(...), array_values(array_diff(array_keys($stock), array_keys($data['skus']))));
        $total = count($data['groups']) + count($data['not_on_web']) + count($notInData) + count($data['duplicates']) + ($nonGbp > 0 ? 1 : 0);

        return new SourceBatch($total, $this->records($data, $stock, $notInData, $nonGbp));
    }

    /**
     * The files are left where they are: whatever delivers them replaces them.
     */
    public function completed(): void {}

    /**
     * @param  array{groups: array<string, list<array<string, mixed>>>, not_on_web: list<string>, duplicates: list<string>, skus: array<string, true>}  $data
     * @param  array<string, array<string, string>>  $stock
     * @param  list<string>  $notInData
     * @return Generator<int, RawRecord>
     */
    private function records(array $data, array $stock, array $notInData, int $nonGbp): Generator
    {
        $groups = $data['groups'];

        foreach (array_keys($groups) as $webGroup) {
            $rows = $groups[$webGroup];
            unset($groups[$webGroup]);

            foreach ($rows as $index => $row) {
                $rows[$index][BeeswiftColumns::STOCK] = $stock[$row[BeeswiftColumns::ITEM]] ?? null;
            }

            yield new RawRecord(
                externalId: (string) $webGroup,
                payload: ['rows' => $rows],
                name: $rows[0][BeeswiftColumns::WEB_GROUP_DESCRIPTION] !== '' ? $rows[0][BeeswiftColumns::WEB_GROUP_DESCRIPTION] : $rows[0][BeeswiftColumns::DESCRIPTION],
            );

            unset($rows);
        }

        foreach ($data['not_on_web'] as $sku) {
            yield new RawRecord(externalId: $sku, outOfScope: 'not_on_web', name: $sku);
        }

        foreach ($notInData as $sku) {
            yield new RawRecord(externalId: $sku, outOfScope: 'not_in_data_file', name: $sku);
        }

        foreach ($data['duplicates'] as $sku) {
            yield new RawRecord(externalId: $sku, error: 'listed more than once in the product data file; the first row was used.', name: $sku);
        }

        if ($nonGbp > 0) {
            yield new RawRecord(
                externalId: '(stock list currency)',
                error: "{$nonGbp} rows of the stock and price list are priced in a currency other than GBP. Their price was dropped, never converted, so they are not imported.",
            );
        }
    }

    /**
     * The stock and price list by SKU, with the columns the mapper uses. A row not in GBP loses its price, so it can never
     * become a listing price.
     *
     * @return array{0: array<string, array<string, string>>, 1: int} The rows, and how many were not in GBP.
     */
    private function stockRows(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw SourceAborted::because('The Beeswift stock and price list '.basename($path).' could not be opened.');
        }

        try {
            $header = null;
            $rows = [];
            $nonGbp = 0;
            $number = 0;

            while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($line === [null]) {
                    continue;
                }

                if ($header === null) {
                    $header = array_map(fn (?string $name): string => trim((string) $name), $line);
                    // A UTF-8 byte order mark would otherwise become part of the first name.
                    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]) ?? $header[0];
                    $missing = array_values(array_diff(BeeswiftColumns::REQUIRED_STOCK, $header));

                    if ($missing !== []) {
                        throw SourceAborted::because('The Beeswift stock and price list '.basename($path).' is missing expected columns: '.implode(', ', $missing).'.');
                    }

                    continue;
                }

                $number++;

                if (count($line) !== count($header)) {
                    throw SourceAborted::because(sprintf('Row %d of %s has %d columns, expected %d.', $number, basename($path), count($line), count($header)));
                }

                $row = array_combine($header, array_map(fn (?string $value): string => trim((string) $value), $line));
                $sku = $row['SKU'];

                if ($sku === '' || isset($rows[$sku])) {
                    continue;
                }

                if (strtoupper($row['Curr']) !== 'GBP') {
                    $row['Price'] = '';
                    $nonGbp++;
                }

                $rows[$sku] = array_intersect_key($row, array_flip(BeeswiftColumns::KEPT_STOCK));
            }
        } finally {
            fclose($handle);
        }

        if ($header === null || $number === 0) {
            throw SourceAborted::because('The Beeswift stock and price list '.basename($path).' has no data rows.');
        }

        return [$rows, $nonGbp];
    }

    /**
     * The product data file, grouped by Web Group in the order the groups first appear.
     *
     * @return array{groups: array<string, list<array<string, mixed>>>, not_on_web: list<string>, duplicates: list<string>, skus: array<string, true>}
     */
    private function dataRows(string $path): array
    {
        $names = null;
        $wanted = [];
        $groups = [];
        $notOnWeb = [];
        $duplicates = [];
        $skus = [];

        foreach ((new XlsxReader($path))->rows() as $cells) {
            if ($names === null) {
                $names = array_map(trim(...), $cells);
                $missing = array_values(array_diff(BeeswiftColumns::REQUIRED_DATA, $names));

                if ($missing !== []) {
                    throw SourceAborted::because('The Beeswift product data file '.basename($path).' is missing expected columns: '.implode(', ', $missing).'.');
                }

                $wanted = array_filter($names, fn (string $name): bool => in_array($name, BeeswiftColumns::KEPT_DATA, true));

                continue;
            }

            $row = array_fill_keys(BeeswiftColumns::KEPT_DATA, '');

            foreach ($wanted as $index => $name) {
                if (isset($cells[$index])) {
                    $row[$name] = trim($cells[$index]);
                }
            }

            $sku = $row[BeeswiftColumns::ITEM];

            if ($sku === '') {
                continue;
            }

            if (isset($skus[$sku])) {
                $duplicates[] = $sku;

                continue;
            }

            $skus[$sku] = true;

            if ($row[BeeswiftColumns::WEB_GROUP] === '' || $row[BeeswiftColumns::CATEGORY] === '') {
                $notOnWeb[] = $sku;

                continue;
            }

            $groups[$row[BeeswiftColumns::WEB_GROUP]][] = $row;
        }

        if ($names === null || $skus === []) {
            throw SourceAborted::because('The Beeswift product data file '.basename($path).' has no data rows.');
        }

        return ['groups' => $groups, 'not_on_web' => $notOnWeb, 'duplicates' => $duplicates, 'skus' => $skus];
    }

    private function newest(string $extension, string $label): string
    {
        $directory = (string) $this->config['incoming_path'];
        $files = [];

        foreach (is_dir($directory) ? (scandir($directory) ?: []) : [] as $name) {
            // `~$name.xlsx` is the lock file Excel leaves beside an open workbook.
            if (str_starts_with($name, '~$') || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== $extension) {
                continue;
            }

            $files[$directory.DIRECTORY_SEPARATOR.$name] = (int) filemtime($directory.DIRECTORY_SEPARATOR.$name);
        }

        if ($files === []) {
            throw SourceAborted::because("No Beeswift {$label} (.{$extension}) was found in {$directory}.");
        }

        arsort($files);

        return (string) array_key_first($files);
    }

    /**
     * A file older than the configured age, or dated in the future, is not trusted. Switched off when the age is 0.
     */
    private function assertFresh(string $path, string $label): void
    {
        $maxAge = (int) ($this->config['max_age_hours'] ?? 0);

        if ($maxAge <= 0) {
            return;
        }

        $modified = CarbonImmutable::createFromTimestamp((int) filemtime($path));

        if ($modified->gt(now()->addMinutes((int) ($this->config['max_future_minutes'] ?? 60)))) {
            throw SourceAborted::because("The Beeswift {$label} ".basename($path).' is dated in the future, so it is not trusted.');
        }

        if ($modified->lt(now()->subHours($maxAge))) {
            throw SourceAborted::because("Stale Beeswift {$label}: ".basename($path)." was last changed {$modified->toDateTimeString()}, more than {$maxAge} hours ago.");
        }
    }
}
