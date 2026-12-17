<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Seo\FingerprintRefresher;
use Illuminate\Console\Command;

final class FingerprintContent extends Command
{
    protected $signature = 'seo:fingerprint {--chunk=200 : Products per batch}';

    protected $description = 'Recalculate each product\'s content hash and move its sitemap lastmod only when the content changed';

    public function handle(FingerprintRefresher $refresher): int
    {
        $counts = $refresher->run(max(1, (int) $this->option('chunk')));

        $this->info(sprintf(
            'Fingerprints: %d new (dated from created_at), %d changed (dated now), %d unchanged, %d removed.',
            $counts['new'],
            $counts['changed'],
            $counts['unchanged'],
            $counts['removed'],
        ));

        return self::SUCCESS;
    }
}
