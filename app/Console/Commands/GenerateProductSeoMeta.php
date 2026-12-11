<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Catalogue\Seo\ProductSeoMetaSync;
use Illuminate\Console\Command;

final class GenerateProductSeoMeta extends Command
{
    protected $signature = 'catalogue:generate-seo-meta';

    protected $description = 'Generate a meta title and description for every product that does not have one yet, flagging any that need a human override';

    public function handle(ProductSeoMetaSync $sync): int
    {
        $report = $sync->sync();

        $this->info(sprintf(
            '%d product(s) given a meta title and description, %d flagged for review.',
            $report->created,
            $report->flaggedForReview,
        ));

        return self::SUCCESS;
    }
}
