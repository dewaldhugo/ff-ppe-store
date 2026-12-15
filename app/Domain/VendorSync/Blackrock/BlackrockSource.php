<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

use App\Domain\VendorSync\Contracts\VendorSource;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Data\SourceBatch;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use App\Domain\VendorSync\Support\XlsxReader;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Str;

/**
 * Reads the two Blackrock files from the incoming folder and joins them on the item number (docs/vendorsync.md, Blackrock): the
 * customer price list (Excel, every Rodo brand, only Blackrock is read) and the stock report (CSV). How the files get to the
 * folder is not this class's business.
 *
 * One raw record per product: the price list rows that share a product name and packaging (`BlackrockDescription`), each with
 * its stock report row or null. A price list row is the master: no price, no product. Two kinds of stock report row therefore
 * make no product and come out as records already marked out of scope, so the run report counts them: a Blackrock row the price
 * list does not have (`not_priced`, nothing says what it costs), and one of those that shares a barcode with a priced SKU
 * (`repack_of_priced`, the same product in a plain polybag under another code, which is never added to the priced SKU's stock).
 */
final class BlackrockSource implements VendorSource
{
    /**
     * @param  array<string, mixed>  $config  The `vendorsync.blackrock` config.
     * @param  string|null  $priceListFile  Read this price list instead of the newest .xlsx in the incoming folder.
     * @param  string|null  $stockFile  Read this stock report instead of the newest .csv in the incoming folder.
     */
    public function __construct(
        private readonly array $config,
        private readonly ?string $priceListFile = null,
        private readonly ?string $stockFile = null,
    ) {}

    public function fetch(): SourceBatch
    {
        $pricePath = $this->priceListFile ?? $this->newest('xlsx', 'price list');
        $stockPath = $this->stockFile ?? $this->newest('csv', 'stock report');

        // Only the stock report is a daily file. The price list is sent when Rodo reprices, so its age says nothing.
        $this->assertFresh($stockPath);

        $priced = $this->priceListRows($pricePath);
        $stock = $this->stockRows($stockPath);

        $groups = [];

        foreach ($priced['rows'] as $row) {
            $row['stock'] = $stock[$row['item']] ?? null;
            $parsed = BlackrockDescription::parse($row['description']);
            $groups[$parsed->productKey()]['stem'] ??= $parsed->productName();
            $groups[$parsed->productKey()]['packaging'] ??= $parsed->packaging;
            $groups[$parsed->productKey()]['rows'][] = $row + [
                'colour' => $parsed->colour,
                'leg' => $parsed->leg,
                'size' => $parsed->size,
                'uk' => $parsed->uk,
                'eu' => $parsed->eu,
                'unparsed' => $parsed->unparsed,
            ];
        }

        $stockOnly = $this->stockOnly($stock, $priced['rows']);

        $total = count($groups) + count($stockOnly) + count($priced['duplicates']);

        $matcher = new BlackrockPageMatcher($this->pages(), $this->config['page_overrides'] ?? []);

        return new SourceBatch($total, $this->records($groups, $stockOnly, $priced['duplicates'], $matcher));
    }

    /**
     * The saved website pages (`vendorsync:blackrock-pages`) by slug. No folder, or a file that is not a page, gives none: the
     * website only adds detail, so a run never depends on it.
     *
     * @return array<string, array<string, mixed>>
     */
    private function pages(): array
    {
        $directory = $this->config['web']['path'] ?? null;
        $pages = [];

        if (! is_string($directory) || ! is_dir($directory)) {
            return $pages;
        }

        foreach (glob($directory.DIRECTORY_SEPARATOR.'*.json') ?: [] as $file) {
            $page = json_decode((string) file_get_contents($file), true);

            if (is_array($page) && is_string($page['slug'] ?? null) && $page['slug'] !== '') {
                $pages[$page['slug']] = $page;
            }
        }

        ksort($pages);

        return $pages;
    }

    /**
     * The files are left where they are: whatever delivers them replaces them.
     */
    public function completed(): void {}

    /**
     * @param  array<string, array{stem: string, packaging: ?string, rows: list<array<string, mixed>>}>  $groups
     * @param  array<string, string>  $stockOnly  Item number to the out of scope reason.
     * @param  list<string>  $duplicates
     * @return Generator<int, RawRecord>
     */
    private function records(array $groups, array $stockOnly, array $duplicates, BlackrockPageMatcher $matcher): Generator
    {
        // The same product sold packed several ways is several products with one name: the mapper tells them apart by packing.
        $names = array_count_values(array_map(fn (array $group): string => mb_strtolower($group['stem']), $groups));

        foreach ($groups as $group) {
            $sections = array_values(array_unique(array_map(fn (array $row): string => (string) $row['section'], $group['rows'])));

            $externalId = Str::slug($group['stem'].' '.($group['packaging'] ?? ''));
            $page = $matcher->match($externalId, $group['stem'], array_map(fn (array $row): string => (string) $row['item'], $group['rows']));

            yield new RawRecord(
                externalId: $externalId,
                payload: [
                    'stem' => $group['stem'],
                    'packaging' => $group['packaging'],
                    'sharedName' => $names[mb_strtolower($group['stem'])] > 1,
                    'sections' => $sections,
                    'rows' => $group['rows'],
                    'page' => $page['page'],
                    'pageBy' => $page['by'],
                    'pageIssue' => $page['issue'],
                ],
                name: $group['stem'],
            );
        }

        foreach ($stockOnly as $item => $reason) {
            yield new RawRecord(externalId: (string) $item, outOfScope: $reason, name: (string) $item);
        }

        foreach ($duplicates as $item) {
            yield new RawRecord(externalId: $item, error: 'listed more than once in the price list; the first row was used.', name: $item);
        }
    }

    /**
     * The Blackrock rows of the price list, in file order, each with the section row above it. A section row has text in the
     * first column and no product code. A row of another Rodo brand is not this vendor's and is dropped without a trace.
     *
     * @return array{rows: list<array<string, string>>, duplicates: list<string>}
     */
    private function priceListRows(string $path): array
    {
        $columns = null;
        $section = '';
        $rows = [];
        $seen = [];
        $duplicates = [];

        foreach ((new XlsxReader($path, BlackrockColumns::PRICE_LIST_SHEET))->rows() as $cells) {
            if ($columns === null) {
                $found = array_flip(array_map(fn (string $name): string => trim((string) preg_replace('/\s+/', ' ', $name)), $cells));

                if (array_diff(BlackrockColumns::REQUIRED_PRICE_LIST, array_keys($found)) === []) {
                    $columns = $found;
                }

                continue;
            }

            $cell = fn (string $name): string => trim((string) ($cells[$columns[$name]] ?? ''));
            $code = $cell(BlackrockColumns::CODE);

            if ($code === '') {
                $text = trim((string) ($cells[1] ?? ''));

                // A heading row. The note at the foot of the sheet (`*refers to ...`) is not a section.
                if ($text !== '' && ! str_starts_with($text, '*')) {
                    $section = $text;
                }

                continue;
            }

            if (strcasecmp($cell(BlackrockColumns::BRAND), BlackrockColumns::BRAND_NAME) !== 0) {
                continue;
            }

            if (isset($seen[$code])) {
                $duplicates[] = $code;

                continue;
            }

            $seen[$code] = true;

            $rows[] = [
                'item' => $code,
                'description' => $cell(BlackrockColumns::DESCRIPTION),
                'barcode' => $cell(BlackrockColumns::BARCODE),
                'multiple' => $cell(BlackrockColumns::MULTIPLE),
                'price' => $cell(BlackrockColumns::PRICE),
                'section' => $section,
            ];
        }

        if ($columns === null) {
            throw SourceAborted::because('The Blackrock price list '.basename($path)." does not have a '".BlackrockColumns::PRICE_LIST_SHEET."' sheet with the expected columns (".implode(', ', BlackrockColumns::REQUIRED_PRICE_LIST).').');
        }

        if ($rows === []) {
            throw SourceAborted::because('The Blackrock price list '.basename($path).' has no Blackrock rows.');
        }

        return ['rows' => $rows, 'duplicates' => $duplicates];
    }

    /**
     * The Blackrock rows of the stock report by item number. The report carries every Rodo brand, and a Blackrock row says so
     * in its description. The first of an item listed twice is kept.
     *
     * @return array<string, array{qty: string, due: string, category: string, barcode: string, description: string}>
     */
    private function stockRows(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw SourceAborted::because('The Blackrock stock report '.basename($path).' could not be opened.');
        }

        try {
            $header = null;
            $rows = [];
            $number = 0;

            while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($line === [null]) {
                    continue;
                }

                if ($header === null) {
                    $header = array_map(fn (?string $name): string => trim((string) $name), $line);
                    // A UTF-8 byte order mark would otherwise become part of the first name.
                    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]) ?? $header[0];
                    $missing = array_values(array_diff(BlackrockColumns::REQUIRED_STOCK, $header));

                    if ($missing !== []) {
                        throw SourceAborted::because('The Blackrock stock report '.basename($path).' is missing expected columns: '.implode(', ', $missing).'.');
                    }

                    continue;
                }

                $number++;

                if (count($line) !== count($header)) {
                    throw SourceAborted::because(sprintf('Row %d of %s has %d columns, expected %d.', $number, basename($path), count($line), count($header)));
                }

                $row = array_combine($header, array_map(fn (?string $value): string => trim((string) $value), $line));
                $item = $row[BlackrockColumns::ITEM];

                if ($item === '' || isset($rows[$item]) || ! str_contains(strtolower($row[BlackrockColumns::STOCK_DESCRIPTION]), BlackrockColumns::STOCK_BRAND_MARKER)) {
                    continue;
                }

                $rows[$item] = [
                    'qty' => $row[BlackrockColumns::QUANTITY],
                    'due' => $row[BlackrockColumns::DUE],
                    'category' => $row[BlackrockColumns::CATEGORY],
                    'barcode' => $row[BlackrockColumns::STOCK_BARCODE],
                    'description' => $row[BlackrockColumns::STOCK_DESCRIPTION],
                ];
            }
        } finally {
            fclose($handle);
        }

        if ($header === null || $number === 0) {
            throw SourceAborted::because('The Blackrock stock report '.basename($path).' has no data rows.');
        }

        return $rows;
    }

    /**
     * The stock report's Blackrock items that the price list does not have, with why they make no product.
     *
     * @param  array<string, array<string, string>>  $stock
     * @param  list<array<string, string>>  $priced
     * @return array<string, string>
     */
    private function stockOnly(array $stock, array $priced): array
    {
        $pricedItems = array_flip(array_column($priced, 'item'));
        $pricedBarcodes = array_flip(array_filter(array_column($priced, 'barcode'), fn (string $barcode): bool => $barcode !== ''));
        $out = [];

        // PHP turns a numeric item number into an integer array key, so the keys are made strings again.
        foreach (array_map(strval(...), array_keys($stock)) as $item) {
            if (isset($pricedItems[$item])) {
                continue;
            }

            $barcode = $stock[$item]['barcode'];
            $out[$item] = $barcode !== '' && isset($pricedBarcodes[$barcode]) ? BlackrockColumns::REPACK : BlackrockColumns::NOT_PRICED;
        }

        return $out;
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
            throw SourceAborted::because("No Blackrock {$label} (.{$extension}) was found in {$directory}.");
        }

        arsort($files);

        return (string) array_key_first($files);
    }

    /**
     * A stock report older than the configured age, or dated in the future, is not trusted. Switched off when the age is 0.
     */
    private function assertFresh(string $path): void
    {
        $maxAge = (int) ($this->config['max_age_hours'] ?? 0);

        if ($maxAge <= 0) {
            return;
        }

        $modified = CarbonImmutable::createFromTimestamp((int) filemtime($path));

        if ($modified->gt(now()->addMinutes((int) ($this->config['max_future_minutes'] ?? 60)))) {
            throw SourceAborted::because('The Blackrock stock report '.basename($path).' is dated in the future, so it is not trusted.');
        }

        if ($modified->lt(now()->subHours($maxAge))) {
            throw SourceAborted::because('Stale Blackrock stock report: '.basename($path)." was last changed {$modified->toDateTimeString()}, more than {$maxAge} hours ago.");
        }
    }
}
