<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Stanley;

use App\Domain\VendorSync\Contracts\VendorSource;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Data\SourceBatch;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use App\Domain\VendorSync\Support\XlsxReader;
use Carbon\CarbonImmutable;
use Generator;

/**
 * Reads the one Stanley workbook from the incoming folder (docs/vendorsync.md, Stanley): a wholesale price list, not a live
 * feed, read once for a one-off import. `PriceList` has one row per product code (`{style}-{colour code}`), with its cost and
 * safety rating; `BarCodes` has one row per sellable size of a product code, the authoritative source of sizes and EANs. No
 * stock quantity exists anywhere in the workbook, so every variant carries no vendor stock figure of its own (the mapper
 * applies the configured placeholder).
 *
 * One raw record per style (the product code with its trailing colour code removed), with every colour row of that style
 * and, on each, its size rows from `BarCodes`.
 */
final class StanleySource implements VendorSource
{
    /**
     * @param  array<string, mixed>  $config  The `vendorsync.stanley` config.
     * @param  string|null  $file  Read this workbook instead of the newest .xlsx in the incoming folder.
     */
    public function __construct(
        private readonly array $config,
        private readonly ?string $file = null,
    ) {}

    public function fetch(): SourceBatch
    {
        $path = $this->file ?? $this->newest();

        $this->assertFresh($path);

        $priceList = $this->priceListRows($path);
        $barCodes = $this->barCodeRows($path);

        $styles = [];

        foreach ($priceList as $row) {
            $styles[$row['style']][] = $row;
        }

        return new SourceBatch(count($styles), $this->records($styles, $barCodes));
    }

    /**
     * The file is left where it is: whatever delivers it replaces it.
     */
    public function completed(): void {}

    /**
     * @param  array<string, list<array<string, string>>>  $styles
     * @param  array<string, list<array<string, string>>>  $barCodes
     * @return Generator<int, RawRecord>
     */
    private function records(array $styles, array $barCodes): Generator
    {
        foreach ($styles as $style => $colours) {
            foreach ($colours as $index => $colour) {
                $colours[$index]['sizes'] = $barCodes[$colour['code']] ?? [];
            }

            yield new RawRecord(
                externalId: $style,
                payload: ['colours' => $colours],
                name: $colours[0]['name'],
            );
        }
    }

    /**
     * @return list<array{style: string, code: string, colourCode: string, name: string, safetyRating: string, cost: string}>
     */
    private function priceListRows(string $path): array
    {
        $rows = [];

        foreach ($this->sheetRows($path, StanleyColumns::PRICE_LIST_SHEET, StanleyColumns::REQUIRED_PRICE_LIST, StanleyColumns::PRODUCT_CODE) as $row) {
            $code = $row[StanleyColumns::PRODUCT_CODE];
            [$style, $colourCode] = $this->splitCode($code);

            $rows[] = [
                'style' => $style,
                'code' => $code,
                'colourCode' => $colourCode,
                'name' => $row[StanleyColumns::PRODUCT] ?? $code,
                'safetyRating' => $row[StanleyColumns::SAFETY_RATING] ?? '',
                'cost' => $row[StanleyColumns::COST] ?? '',
            ];
        }

        if ($rows === []) {
            throw SourceAborted::because('The Stanley price list '.basename($path).' has no product rows.');
        }

        return $rows;
    }

    /**
     * Grouped by the product code (style and colour, the size removed): one entry per sellable size, with its EAN and the
     * size word taken from the end of the row's own name (`Stanley Michigan Stone 7` => `7`, `Huntsville Trousers Black
     * 30/29` => `30/29`). A code of just `{style}-{colour}`, with no third part (the internal knee pads, the belt), names no
     * size of its own: its one row is kept under its own code with a null size, One Size with that EAN.
     *
     * @return array<string, list<array{code: string, size: ?string, ean: string}>>
     */
    private function barCodeRows(string $path): array
    {
        $grouped = [];

        foreach ($this->sheetRows($path, StanleyColumns::BAR_CODES_SHEET, StanleyColumns::REQUIRED_BAR_CODES, StanleyColumns::ITEM_CODE) as $row) {
            $item = $row[StanleyColumns::ITEM_CODE];
            $ean = $row[StanleyColumns::EAN] ?? '';
            $parts = explode('-', $item);

            if (count($parts) < 2) {
                continue;
            }

            if (count($parts) === 2) {
                $grouped[$item][] = ['code' => $item, 'size' => null, 'ean' => $ean];

                continue;
            }

            $words = preg_split('/\s+/', trim($row[StanleyColumns::ITEM] ?? ''));
            $size = $words === false || $words === [] ? '' : (string) end($words);

            if ($size === '') {
                continue;
            }

            $code = implode('-', array_slice($parts, 0, 2));
            $grouped[$code][] = ['code' => $item, 'size' => $size, 'ean' => $ean];
        }

        return $grouped;
    }

    /**
     * Rows of a sheet from its header row (found by the first row containing every required header) to the row before the
     * first one missing the key column, keyed by header text.
     *
     * @param  list<string>  $required
     * @return Generator<int, array<string, string>>
     */
    private function sheetRows(string $path, string $sheet, array $required, string $keyColumn): Generator
    {
        $columns = null;

        foreach ((new XlsxReader($path, $sheet))->rows() as $cells) {
            if ($columns === null) {
                $found = array_flip($cells);
                $missing = array_values(array_diff($required, array_keys($found)));

                if ($missing !== []) {
                    continue;
                }

                $columns = $found;

                continue;
            }

            $key = isset($columns[$keyColumn]) ? trim((string) ($cells[$columns[$keyColumn]] ?? '')) : '';

            if ($key === '') {
                // A styled Excel file can repeat a blank row before the sheet's own notes section; the data has ended.
                if (count($cells) <= 1) {
                    break;
                }

                continue;
            }

            $row = [];

            foreach ($columns as $name => $index) {
                $row[$name] = trim((string) ($cells[$index] ?? ''));
            }

            yield $row;
        }

        if ($columns === null) {
            throw SourceAborted::because("The Stanley workbook's '{$sheet}' sheet does not have the expected columns (".implode(', ', $required).').');
        }
    }

    /**
     * `{style}{...}-{colour code}` split on the last hyphen (`STA20053A-179` => `STA20053A`, `179`).
     *
     * @return array{0: string, 1: string}
     */
    private function splitCode(string $code): array
    {
        $pos = strrpos($code, '-');

        return $pos === false ? [$code, ''] : [substr($code, 0, $pos), substr($code, $pos + 1)];
    }

    private function newest(): string
    {
        $directory = (string) $this->config['incoming_path'];
        $files = [];

        foreach (is_dir($directory) ? (scandir($directory) ?: []) : [] as $name) {
            if (str_starts_with($name, '~$') || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'xlsx') {
                continue;
            }

            $files[$directory.DIRECTORY_SEPARATOR.$name] = (int) filemtime($directory.DIRECTORY_SEPARATOR.$name);
        }

        if ($files === []) {
            throw SourceAborted::because("No Stanley price list (.xlsx) was found in {$directory}.");
        }

        arsort($files);

        return (string) array_key_first($files);
    }

    /**
     * A file older than the configured age, or dated in the future, is not trusted. Switched off when the age is 0.
     */
    private function assertFresh(string $path): void
    {
        $maxAge = (int) ($this->config['max_age_hours'] ?? 0);

        if ($maxAge <= 0) {
            return;
        }

        $modified = CarbonImmutable::createFromTimestamp((int) filemtime($path));

        if ($modified->gt(now()->addMinutes((int) ($this->config['max_future_minutes'] ?? 60)))) {
            throw SourceAborted::because('The Stanley price list '.basename($path).' is dated in the future, so it is not trusted.');
        }

        if ($modified->lt(now()->subHours($maxAge))) {
            throw SourceAborted::because('Stale Stanley price list: '.basename($path)." was last changed {$modified->toDateTimeString()}, more than {$maxAge} hours ago.");
        }
    }
}
