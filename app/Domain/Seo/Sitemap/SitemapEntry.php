<?php

declare(strict_types=1);

namespace App\Domain\Seo\Sitemap;

use Carbon\CarbonInterface;

final readonly class SitemapEntry
{
    public function __construct(
        public string $url,
        public CarbonInterface $lastModified,
    ) {}
}
