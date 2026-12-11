<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Seo;

use App\Models\ProductSeoMeta;
use Lunar\Models\Product;

/**
 * Creates the product_seo_meta row for a product that does not have one yet: generates its title and
 * description (App\Domain\Catalogue\Seo\ProductMetaTags) and flags it for review when they do not pass
 * the acceptability check. A product that already has a row is left alone: descriptions rarely change,
 * so running this again is meant to catch up new products, not refresh existing ones.
 */
final class ProductSeoMetaSync
{
    public function __construct(private readonly ProductMetaTags $metaTags) {}

    public function sync(): SeoMetaSyncReport
    {
        $created = 0;
        $flagged = 0;

        Product::query()
            ->whereNotIn('id', function ($query): void {
                $query->select('product_id')->from('product_seo_meta');
            })
            ->with('brand')
            ->chunkById(200, function ($products) use (&$created, &$flagged): void {
                foreach ($products as $product) {
                    $title = $this->metaTags->generateTitle($product);
                    $description = $this->metaTags->generateDescription($product);
                    $evaluation = $this->metaTags->evaluate($product, $title, $description);

                    ProductSeoMeta::query()->create([
                        'product_id' => $product->id,
                        'generated_title' => $title,
                        'generated_description' => $description,
                        'needs_review' => $evaluation['needsReview'],
                        'review_reason' => $evaluation['reason'],
                    ]);

                    $created++;

                    if ($evaluation['needsReview']) {
                        $flagged++;
                    }
                }
            });

        return new SeoMetaSyncReport($created, $flagged);
    }
}
