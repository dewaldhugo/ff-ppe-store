<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Seo;

/**
 * What App\Domain\Catalogue\Seo\ProductSeoMetaSync did on one run.
 */
final class SeoMetaSyncReport
{
    public function __construct(
        public readonly int $created,
        public readonly int $flaggedForReview,
    ) {}
}
