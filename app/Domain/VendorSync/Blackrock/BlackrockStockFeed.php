<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

use App\Domain\VendorSync\Contracts\StockFeed;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use Closure;

/**
 * The daily stock report as a stock feed (`vendorsync:stock BR`): the newest .csv of the incoming folder, read without the price
 * list. The figure of a SKU is its `Available Stock`; the safety buffer is taken off by `StockSync`, as for every vendor.
 *
 * A SKU the report no longer lists has no stock, as in the catalogue run (a SKU the report does not have is 0 there): every SKU
 * already imported but missing from the report is given 0. A report with no Blackrock row at all is refused instead, so a wrong
 * or empty file never takes the whole range off sale. Rows for SKUs that are not imported are ignored by `StockSync`.
 */
final readonly class BlackrockStockFeed implements StockFeed
{
    /**
     * @param  array<string, mixed>  $config  The `vendorsync.blackrock` config.
     * @param  Closure(): list<string>  $importedSkus  The vendor SKUs already imported.
     * @param  string|null  $stockFile  Read this report instead of the newest .csv in the incoming folder.
     */
    public function __construct(private array $config, private Closure $importedSkus, private ?string $stockFile = null) {}

    public function stockBySku(): array
    {
        $report = new BlackrockStockReport($this->config, $this->stockFile);
        $rows = $report->rows($report->path());

        if ($rows === []) {
            throw SourceAborted::because('The Blackrock stock report has no Blackrock rows, so no stock was changed.');
        }

        $stock = [];

        foreach (($this->importedSkus)() as $sku) {
            $stock[$sku] = 0;
        }

        // PHP turns a numeric item number into an integer array key, so the keys are made strings again.
        foreach ($rows as $item => $row) {
            $stock[(string) $item] = BlackrockStockReport::quantity($row['qty']);
        }

        return $stock;
    }
}
