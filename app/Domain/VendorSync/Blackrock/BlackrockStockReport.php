<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

use App\Domain\VendorSync\Exceptions\SourceAborted;
use Carbon\CarbonImmutable;

/**
 * The Blackrock stock report (CSV), the one file Rodo sends daily: which file it is, whether it is fresh enough to trust, and its
 * Blackrock rows by item number. Shared by the catalogue source (which joins the rows to the price list) and the stock feed
 * (`vendorsync:stock BR`), so both read it the same way.
 */
final readonly class BlackrockStockReport
{
    /**
     * @param  array<string, mixed>  $config  The `vendorsync.blackrock` config.
     * @param  string|null  $file  Read this report instead of the newest .csv in the incoming folder.
     */
    public function __construct(private array $config, private ?string $file = null) {}

    /**
     * The report to read, once it is known to be fresh: a report older than the configured age, or dated in the future, aborts.
     */
    public function path(): string
    {
        $path = $this->file ?? self::newest($this->config, 'csv', 'stock report');

        $this->assertFresh($path);

        return $path;
    }

    /**
     * The Blackrock rows of the stock report by item number. The report carries every Rodo brand, and a Blackrock row says so
     * in its description. The first of an item listed twice is kept.
     *
     * @return array<string, array{qty: string, due: string, category: string, barcode: string, description: string}>
     */
    public function rows(string $path): array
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
     * A report's available stock as units: a figure with thousands separators is read as written, and a blank or negative one is 0.
     */
    public static function quantity(?string $figure): int
    {
        return max(0, (int) str_replace(',', '', (string) $figure));
    }

    /**
     * The newest file with this extension in the incoming folder.
     *
     * @param  array<string, mixed>  $config
     */
    public static function newest(array $config, string $extension, string $label): string
    {
        $directory = (string) $config['incoming_path'];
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
