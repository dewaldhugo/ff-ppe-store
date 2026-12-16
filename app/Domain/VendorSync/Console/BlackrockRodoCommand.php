<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Console;

use App\Domain\VendorSync\Blackrock\BlackrockRodoFetcher;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use Illuminate\Console\Command;

final class BlackrockRodoCommand extends Command
{
    protected $signature = 'vendorsync:blackrock-rodo
        {--all : Read every priced SKU, not only those of products with no page on the brand website}
        {--limit= : Only read this many SKUs that are not saved yet (a test run)}
        {--refresh : Read the SKUs again, replacing the saved ones}';

    protected $description = "Save Rodo's web shop data (description, key points, rating, pictures, product data sheet) for the Blackrock products the brand website has no page for, for the Blackrock import to read. Run vendorsync:blackrock-pages first";

    public function handle(BlackrockRodoFetcher $fetcher): int
    {
        $skus = [];

        foreach (app('vendorsync.source.BR')->fetch()->records as $record) {
            if ($record->outOfScope !== null || $record->error !== null || ! is_array($record->payload['rows'] ?? null)) {
                continue;
            }

            if (! $this->option('all') && ($record->payload['page'] ?? null) !== null) {
                continue;
            }

            foreach ($record->payload['rows'] as $row) {
                $skus[] = (string) $row['item'];
            }
        }

        $limit = filled($this->option('limit')) ? max(1, (int) $this->option('limit')) : null;
        $refresh = (bool) $this->option('refresh');

        if ($limit !== null) {
            $directory = (string) config('vendorsync.blackrock.rodo.path');
            $skus = array_slice(array_values(array_filter($skus, fn (string $sku): bool => $refresh || ! is_file($directory.DIRECTORY_SEPARATOR.$sku.'.json'))), 0, $limit);
        }

        $this->line(count($skus).' SKU(s) to read from Rodo.');

        try {
            $result = $fetcher->run($skus, $refresh, function (int $asked, int $saved): void {
                $this->line("asked for {$asked}, saved {$saved}");
            });
        } catch (SourceAborted $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result['failed'] as $sku => $reason) {
            $this->warn("{$sku}: {$reason}");
        }

        if ($result['missing'] !== []) {
            $this->warn(count($result['missing']).' SKU(s) are not on the Rodo web shop: '.implode(', ', array_slice($result['missing'], 0, 20)).(count($result['missing']) > 20 ? ', ...' : ''));
        }

        $this->info(sprintf(
            '%d SKU(s): %d saved, %d already saved and kept, %d not on the shop, %d failed.',
            $result['total'],
            $result['saved'],
            $result['kept'],
            count($result['missing']),
            count($result['failed']),
        ));

        return self::SUCCESS;
    }
}
