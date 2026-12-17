<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Catalogue\Seo\OgImageComposer;
use Illuminate\Console\Command;
use Lunar\Models\Product;

/**
 * Composes the og image (1200 x 630, white, product contained with 5% padding) of published products into
 * storage/app/public/og. Products that already have one are skipped unless --force. Existing images are never changed.
 */
final class GenerateOgImages extends Command
{
    protected $signature = 'catalogue:generate-og-images
        {--limit= : Stop after this many images are written}
        {--product= : Only this product ID}
        {--force : Write again where an image exists}';

    protected $description = 'Compose the 1200x630 link-preview image of each published product (og/{id}.jpg)';

    public function handle(OgImageComposer $composer): int
    {
        $limit = $this->option('limit') === null ? null : max(1, (int) $this->option('limit'));
        $force = (bool) $this->option('force');
        $written = 0;
        $skipped = 0;
        $noImage = [];

        $query = Product::query()->where('status', 'published')->orderBy('id');

        if ($this->option('product') !== null) {
            $query->whereKey((int) $this->option('product'));
        }

        foreach ($query->lazyById(200) as $product) {
            if ($limit !== null && $written >= $limit) {
                break;
            }

            if (! $force && $composer->exists($product)) {
                $skipped++;

                continue;
            }

            $path = $composer->compose($product);

            if ($path === null) {
                $noImage[] = $product->id;

                continue;
            }

            $written++;
            $this->line($product->id.' | '.$composer->urlFor($product));
        }

        $this->info("Wrote {$written}, skipped {$skipped} that already had one, ".count($noImage).' with no usable image.');

        return self::SUCCESS;
    }
}
