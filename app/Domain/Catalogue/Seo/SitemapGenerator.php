<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Seo;

use App\Domain\Catalogue\Brands\BrandDirectory;
use App\Domain\Catalogue\Brands\BrandTile;
use App\Domain\Catalogue\Urls\CategoryUrl;
use App\Domain\Catalogue\Urls\CollectionPath;
use Illuminate\Support\Carbon;
use Lunar\Models\Collection;
use Lunar\Models\Product;

/**
 * Builds the XML sitemap at /sitemap.xml: every indexable storefront URL, with
 * a last-modified date where one is known. Guest-only or noindex pages
 * (account, cart, checkout, auth) are never included. SitemapController caches
 * the result, since walking every published product is not cheap.
 */
final class SitemapGenerator
{
    /**
     * Static pages with no model behind them, and how often they change.
     *
     * @var list<array{route: string, changeFrequency: string, priority: float}>
     */
    private const array STATIC_PAGES = [
        ['route' => 'home', 'changeFrequency' => 'daily', 'priority' => 1.0],
        ['route' => 'shop', 'changeFrequency' => 'daily', 'priority' => 0.9],
        ['route' => 'brands', 'changeFrequency' => 'weekly', 'priority' => 0.6],
        ['route' => 'about', 'changeFrequency' => 'monthly', 'priority' => 0.5],
        ['route' => 'contact', 'changeFrequency' => 'monthly', 'priority' => 0.5],
        ['route' => 'wear-trials', 'changeFrequency' => 'monthly', 'priority' => 0.5],
        ['route' => 'size-guide', 'changeFrequency' => 'monthly', 'priority' => 0.4],
        ['route' => 'technical-features', 'changeFrequency' => 'monthly', 'priority' => 0.4],
        ['route' => 'videos', 'changeFrequency' => 'monthly', 'priority' => 0.3],
        ['route' => 'tiger-grip', 'changeFrequency' => 'monthly', 'priority' => 0.5],
        ['route' => 'terms', 'changeFrequency' => 'yearly', 'priority' => 0.2],
        ['route' => 'privacy', 'changeFrequency' => 'yearly', 'priority' => 0.2],
        ['route' => 'cookies', 'changeFrequency' => 'yearly', 'priority' => 0.2],
        ['route' => 'accessibility', 'changeFrequency' => 'yearly', 'priority' => 0.2],
        ['route' => 'delivery', 'changeFrequency' => 'yearly', 'priority' => 0.2],
        ['route' => 'returns', 'changeFrequency' => 'yearly', 'priority' => 0.2],
    ];

    public function __construct(
        private readonly CategoryUrl $categoryUrl,
        private readonly CollectionPath $collectionPath,
        private readonly BrandDirectory $brands,
    ) {}

    /**
     * @return list<array{url: string, lastModified: ?Carbon, changeFrequency: string, priority: float}>
     */
    public function entries(): array
    {
        return [
            ...$this->staticPages(),
            ...$this->categories(),
            ...$this->brandPages(),
            ...$this->products(),
        ];
    }

    public function toXml(): string
    {
        $xml = new \XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        foreach ($this->entries() as $entry) {
            $xml->startElement('url');
            $xml->writeElement('loc', $entry['url']);

            if ($entry['lastModified'] !== null) {
                $xml->writeElement('lastmod', $entry['lastModified']->toAtomString());
            }

            $xml->writeElement('changefreq', $entry['changeFrequency']);
            $xml->writeElement('priority', number_format($entry['priority'], 1));
            $xml->endElement();
        }

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /**
     * @return list<array{url: string, lastModified: null, changeFrequency: string, priority: float}>
     */
    private function staticPages(): array
    {
        return array_map(
            fn (array $page): array => [
                'url' => route($page['route']),
                'lastModified' => null,
                'changeFrequency' => $page['changeFrequency'],
                'priority' => $page['priority'],
            ],
            self::STATIC_PAGES,
        );
    }

    /**
     * @return list<array{url: string, lastModified: ?Carbon, changeFrequency: string, priority: float}>
     */
    private function categories(): array
    {
        $paths = $this->collectionPath->all();

        if ($paths === []) {
            return [];
        }

        $collections = Collection::query()
            ->whereIn('id', array_keys($paths))
            ->get(['id', 'updated_at']);

        $entries = [];

        foreach ($collections as $collection) {
            $url = $this->categoryUrl->for($collection);

            if ($url === null) {
                continue;
            }

            $entries[] = [
                'url' => $url,
                'lastModified' => $collection->updated_at,
                'changeFrequency' => 'daily',
                'priority' => 0.8,
            ];
        }

        return $entries;
    }

    /**
     * @return list<array{url: string, lastModified: null, changeFrequency: string, priority: float}>
     */
    private function brandPages(): array
    {
        return array_map(
            fn (BrandTile $tile): array => [
                'url' => route('brands.show', $tile->slug),
                'lastModified' => null,
                'changeFrequency' => 'weekly',
                'priority' => 0.6,
            ],
            $this->brands->withProducts(),
        );
    }

    /**
     * @return list<array{url: string, lastModified: ?Carbon, changeFrequency: string, priority: float}>
     */
    private function products(): array
    {
        $entries = [];

        Product::query()
            ->where('status', 'published')
            ->with('defaultUrl')
            ->whereHas('defaultUrl')
            ->chunkById(200, function ($products) use (&$entries): void {
                foreach ($products as $product) {
                    $entries[] = [
                        'url' => route('product', $product->defaultUrl->slug),
                        'lastModified' => $product->updated_at,
                        'changeFrequency' => 'weekly',
                        'priority' => 0.7,
                    ];
                }
            });

        return $entries;
    }
}
