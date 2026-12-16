<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Console;

use App\Domain\VendorSync\Exceptions\SourceAborted;
use App\Domain\VendorSync\Portwest\PortwestPageFetcher;
use Illuminate\Console\Command;

final class PortwestPagesCommand extends Command
{
    protected $signature = 'vendorsync:portwest-pages
        {--refresh : Fetch every page again, replacing the saved ones}';

    protected $description = 'Save the portwest.com product pages of the one-off Portwest import (description, features, standards, sizes, images) for the catalogue run to read';

    public function handle(PortwestPageFetcher $fetcher): int
    {
        try {
            $result = $fetcher->run((bool) $this->option('refresh'), function (string $url, bool $saved): void {
                $this->line(($saved ? 'saved  ' : 'failed ').$url);
            });
        } catch (SourceAborted $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result['failed'] as $url => $reason) {
            $this->warn("{$url}: {$reason}");
        }

        foreach ($result['unlisted'] as $style => $codes) {
            $this->warn("{$style}: the page also offers ".implode(', ', array_unique($codes)).', which vendorsync.portwest.products does not list.');
        }

        $this->info(sprintf(
            '%d product page(s) listed: %d saved, %d already saved and kept, %d failed.',
            $result['total'],
            $result['saved'],
            $result['kept'],
            count($result['failed']),
        ));

        return $result['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
