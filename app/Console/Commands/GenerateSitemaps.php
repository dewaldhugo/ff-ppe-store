<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Seo\Sitemap\SitemapBuilder;
use App\Domain\Seo\Sitemap\SitemapWriter;
use Illuminate\Console\Command;

final class GenerateSitemaps extends Command
{
    protected $signature = 'seo:sitemaps';

    protected $description = 'Write the sitemap index and its child sitemaps as static files (run seo:fingerprint first)';

    public function handle(SitemapBuilder $builder, SitemapWriter $writer): int
    {
        $set = $builder->build();

        foreach ($set->rejected as $line) {
            $this->warn('Left out: '.$line);
        }

        // A catalogue with no products is a failed build (an index that is down, a wrong database), not a sitemap to publish.
        $products = array_sum(array_map('count', array_filter($set->files, fn (string $file): bool => str_starts_with($file, 'sitemaps/products-'), ARRAY_FILTER_USE_KEY)));

        if ($products === 0) {
            $this->error('No product URLs: the existing sitemap files were left alone.');

            return self::FAILURE;
        }

        $writer->write($set, (string) config('seo.sitemap.directory'));

        $this->info(sprintf('Wrote %d URLs in %d sitemaps (%d left out).', $set->count(), count($set->files), count($set->rejected)));

        return self::SUCCESS;
    }
}
