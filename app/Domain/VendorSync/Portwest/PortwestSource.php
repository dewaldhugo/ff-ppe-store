<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Portwest;

use App\Domain\VendorSync\Contracts\VendorSource;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Data\SourceBatch;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use Generator;

/**
 * The Portwest records of the one-off import (docs/vendorsync.md, Portwest). There is no data file: the products, their colours
 * and the distributor prices are the table the client supplied, held in `vendorsync.portwest.products`. Each product is enriched
 * from the page snapshots `vendorsync:portwest-pages` saved from portwest.com, one file per style and colour. This class only
 * reads those files; it never goes on the network.
 *
 * One raw record per style: the config row and the parsed page of each colour (null for a colour with no snapshot).
 */
final class PortwestSource implements VendorSource
{
    /**
     * @param  array<string, mixed>  $config  The `vendorsync.portwest` config.
     */
    public function __construct(private readonly array $config) {}

    public function fetch(): SourceBatch
    {
        /** @var array<string, array<string, mixed>> $products */
        $products = (array) ($this->config['products'] ?? []);

        if ($products === []) {
            throw SourceAborted::because('vendorsync.portwest.products lists no products.');
        }

        $directory = (string) ($this->config['web']['path'] ?? '');

        $saved = $directory !== '' && is_dir($directory) ? (glob($directory.DIRECTORY_SEPARATOR.'*.json') ?: []) : [];

        if ($saved === []) {
            throw SourceAborted::because("No saved Portwest pages were found in {$directory}. Run php artisan vendorsync:portwest-pages first.");
        }

        return new SourceBatch(count($products), $this->records($products, $directory));
    }

    /**
     * The snapshots are left where they are.
     */
    public function completed(): void {}

    /**
     * @param  array<string, array<string, mixed>>  $products
     * @return Generator<int, RawRecord>
     */
    private function records(array $products, string $directory): Generator
    {
        foreach ($products as $code => $item) {
            $pages = [];

            foreach ((array) ($item['colours'] ?? []) as $colourCode) {
                $pages[(string) $colourCode] = $this->page($directory, (string) $code, (string) $colourCode);
            }

            yield new RawRecord(
                externalId: (string) $code,
                payload: ['item' => $item, 'pages' => $pages],
                name: (string) ($item['name'] ?? $code),
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function page(string $directory, string $code, string $colourCode): ?array
    {
        $file = $directory.DIRECTORY_SEPARATOR.PortwestPage::fileName($code, $colourCode).'.json';

        if (! is_file($file)) {
            return null;
        }

        $page = json_decode((string) file_get_contents($file), true);

        if (! is_array($page)) {
            return null;
        }

        // When the page was fetched changes on every refresh and says nothing about the product.
        unset($page['fetched_at']);

        return $page;
    }
}
