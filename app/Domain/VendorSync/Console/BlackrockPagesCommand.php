<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Console;

use App\Domain\VendorSync\Blackrock\BlackrockPageFetcher;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use Illuminate\Console\Command;

final class BlackrockPagesCommand extends Command
{
    protected $signature = 'vendorsync:blackrock-pages
        {--limit= : Only fetch this many pages that are not saved yet (a test run)}
        {--refresh : Fetch every page again, replacing the saved ones}';

    protected $description = 'Save the product pages of blackrockworkwear.com (from its sitemap) for the Blackrock import to read: description, key points, rating, features, images, specification PDF and video';

    public function handle(BlackrockPageFetcher $fetcher): int
    {
        $limit = filled($this->option('limit')) ? max(1, (int) $this->option('limit')) : null;

        try {
            $result = $fetcher->run($limit, (bool) $this->option('refresh'), function (string $url, bool $saved): void {
                $this->line(($saved ? 'saved  ' : 'failed ').$url);
            });
        } catch (SourceAborted $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($result['failed'] as $url => $reason) {
            $this->warn("{$url}: {$reason}");
        }

        $this->info(sprintf(
            '%d product page(s) in the sitemap: %d saved, %d already saved and kept, %d failed.',
            $result['total'],
            $result['saved'],
            $result['kept'],
            count($result['failed']),
        ));

        return self::SUCCESS;
    }
}
