<?php

declare(strict_types=1);

namespace App\Domain\Seo\Sitemap;

use Carbon\CarbonInterface;

/**
 * What SitemapBuilder produced: the entries of every child sitemap by file name (`sitemaps/pages.xml`), and the URLs the
 * guard refused with the reason.
 */
final readonly class SitemapSet
{
    /**
     * @param  array<string, list<SitemapEntry>>  $files
     * @param  list<string>  $rejected
     */
    public function __construct(
        public array $files,
        public array $rejected,
    ) {}

    /**
     * The newest `lastmod` of a file's entries (every entry has one).
     */
    public function lastModified(string $file): ?CarbonInterface
    {
        $latest = null;

        foreach ($this->files[$file] ?? [] as $entry) {
            if ($latest === null || $entry->lastModified->greaterThan($latest)) {
                $latest = $entry->lastModified;
            }
        }

        return $latest;
    }

    public function count(): int
    {
        return array_sum(array_map('count', $this->files));
    }
}
