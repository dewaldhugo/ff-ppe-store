<?php

declare(strict_types=1);

namespace App\Domain\Seo\Sitemap;

use App\Domain\Catalogue\Brands\BrandDirectory;
use App\Domain\Catalogue\Urls\CategoryUrl;
use App\Domain\Catalogue\Urls\CollectionPath;
use App\Domain\Seo\CanonicalUrl;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lunar\Models\Brand;
use Lunar\Models\Collection;
use Lunar\Models\Product;

/**
 * Works out every URL of the sitemap and its `lastmod`, in four groups: pages, shop (the category pages), brands and
 * products (split into files of `seo.sitemap.urls_per_file`). Only published products with a URL, categories and brands
 * with products. Each URL goes through SitemapGuard, so one that is noindexed, off-site, with a query string or not its
 * own canonical never reaches a file.
 *
 * `lastmod` comes from the content fingerprints (`seo:fingerprint`), never from `updated_at`, which the import touches on
 * every row: a product's own date, a brand's or category's newest product date, a page's date from `config('seo.static_pages')`.
 */
final class SitemapBuilder
{
    /** Pages with no products behind them, in the order they are listed. */
    private const array STATIC_ROUTES = [
        'home', 'about', 'contact', 'wear-trials', 'size-guide', 'technical-features', 'videos', 'tiger-grip', 'careers',
        'terms', 'privacy', 'cookies', 'accessibility', 'delivery', 'returns',
    ];

    public function __construct(
        private readonly SitemapGuard $guard,
        private readonly CanonicalUrl $canonicals,
        private readonly CategoryUrl $categoryUrl,
        private readonly CollectionPath $collectionPath,
        private readonly BrandDirectory $brands,
    ) {}

    public function build(): SitemapSet
    {
        $rejected = [];

        $categories = $this->categories($rejected);
        $brands = $this->brandPages($rejected);

        $pages = $this->pages($rejected);
        $shop = $this->admit([[route('shop'), $this->newest($categories)]], $rejected);
        $brandIndex = $this->admit([[route('brands'), $this->newest($brands)]], $rejected);

        $files = [
            'sitemaps/pages.xml' => $pages,
            'sitemaps/shop.xml' => [...$shop, ...$categories],
            'sitemaps/brands.xml' => [...$brandIndex, ...$brands],
        ];

        $number = 1;

        foreach (array_chunk($this->products($rejected), max(1, (int) config('seo.sitemap.urls_per_file')), false) as $chunk) {
            $files['sitemaps/products-'.$number++.'.xml'] = $chunk;
        }

        return new SitemapSet($files, $rejected);
    }

    /**
     * @param  list<string>  $rejected
     * @return list<SitemapEntry>
     */
    private function pages(array &$rejected): array
    {
        $dates = (array) config('seo.static_pages');
        $default = (string) config('seo.default_lastmod');
        $rows = [];

        foreach (self::STATIC_ROUTES as $name) {
            $rows[] = [route($name), Carbon::parse((string) ($dates[$name] ?? $default))->startOfDay()];
        }

        return $this->admit($rows, $rejected);
    }

    /**
     * @param  list<string>  $rejected
     * @return list<SitemapEntry>
     */
    private function categories(array &$rejected): array
    {
        $paths = $this->collectionPath->all();

        if ($paths === []) {
            return [];
        }

        $dates = $this->categoryDates();
        $rows = [];

        foreach (Collection::query()->whereIn('id', array_keys($paths))->orderBy('id')->get(['id', 'created_at']) as $collection) {
            $url = $this->categoryUrl->for($collection);

            if ($url !== null) {
                // A category with no published product has no product date: its own creation date is stable.
                $rows[] = [$url, $dates[$collection->id] ?? $collection->created_at ?? Carbon::parse((string) config('seo.default_lastmod'))];
            }
        }

        return $this->admit($rows, $rejected);
    }

    /**
     * @param  list<string>  $rejected
     * @return list<SitemapEntry>
     */
    private function brandPages(array &$rejected): array
    {
        $tiles = $this->brands->withProducts();

        if ($tiles === []) {
            return [];
        }

        $byBrandId = $this->newestPerBrand();
        $idsByName = Brand::query()->get(['id', 'name'])->groupBy('name')->map(fn ($brands) => $brands->pluck('id')->all());
        $fallback = Carbon::parse((string) config('seo.default_lastmod'));
        $rows = [];

        foreach ($tiles as $tile) {
            $latest = null;

            foreach ($tile->memberNames as $name) {
                foreach ($idsByName->get($name, []) as $id) {
                    $date = $byBrandId[$id] ?? null;

                    if ($date !== null && ($latest === null || $date->greaterThan($latest))) {
                        $latest = $date;
                    }
                }
            }

            $rows[] = [route('brands.show', $tile->slug), $latest ?? $fallback];
        }

        return $this->admit($rows, $rejected);
    }

    /**
     * @param  list<string>  $rejected
     * @return list<SitemapEntry>
     */
    private function products(array &$rejected): array
    {
        $type = (new Product)->getMorphClass();
        $rows = [];

        Product::query()
            ->where('status', 'published')
            ->whereHas('defaultUrl')
            ->with('defaultUrl')
            ->chunkById(500, function ($products) use ($type, &$rows): void {
                $modified = DB::table('seo_fingerprints')
                    ->where('fingerprintable_type', $type)
                    ->whereIn('fingerprintable_id', $products->modelKeys())
                    ->pluck('content_modified_at', 'fingerprintable_id');

                foreach ($products as $product) {
                    $date = $modified->get($product->id);

                    // No fingerprint yet (seo:fingerprint has not run since the product arrived): its creation date, which is stable.
                    $rows[] = [route('product', $product->defaultUrl->slug), Carbon::parse($date ?? $product->created_at ?? config('seo.default_lastmod'))];
                }
            });

        return $this->admit($rows, $rejected);
    }

    /**
     * Newest content date among the products of each collection and every collection below it.
     *
     * @return array<int, CarbonInterface>
     */
    private function categoryDates(): array
    {
        $direct = $this->publishedProductQuery()
            ->join((new Product)->collections()->getTable().' as cp', 'cp.product_id', '=', 'p.id')
            ->groupBy('cp.collection_id')
            ->selectRaw('cp.collection_id as collection_id, MAX(COALESCE(f.content_modified_at, p.created_at)) as modified')
            ->pluck('modified', 'collection_id');

        $nodes = Collection::query()->get(['id', '_lft', '_rgt'])->keyBy('id');
        $dates = [];

        foreach ($nodes as $node) {
            foreach ($direct as $collectionId => $modified) {
                $child = $nodes->get($collectionId);

                if ($child === null || $child->_lft < $node->_lft || $child->_rgt > $node->_rgt) {
                    continue;
                }

                $date = Carbon::parse($modified);

                if (! isset($dates[$node->id]) || $date->greaterThan($dates[$node->id])) {
                    $dates[$node->id] = $date;
                }
            }
        }

        return $dates;
    }

    /**
     * @return array<int, CarbonInterface>
     */
    private function newestPerBrand(): array
    {
        return $this->publishedProductQuery()
            ->whereNotNull('p.brand_id')
            ->groupBy('p.brand_id')
            ->selectRaw('p.brand_id as brand_id, MAX(COALESCE(f.content_modified_at, p.created_at)) as modified')
            ->pluck('modified', 'brand_id')
            ->map(fn (string $modified): CarbonInterface => Carbon::parse($modified))
            ->all();
    }

    /**
     * Published products (alias p) with their fingerprint, if any (alias f).
     */
    private function publishedProductQuery(): QueryBuilder
    {
        $products = (new Product)->getTable();

        return DB::table($products.' as p')
            ->leftJoin('seo_fingerprints as f', function ($join): void {
                $join->on('f.fingerprintable_id', '=', 'p.id')->where('f.fingerprintable_type', (new Product)->getMorphClass());
            })
            ->where('p.status', 'published')
            ->whereNull('p.deleted_at');
    }

    /**
     * The newest date among entries, or the default date when there are none.
     *
     * @param  list<SitemapEntry>  $entries
     */
    private function newest(array $entries): CarbonInterface
    {
        $latest = null;

        foreach ($entries as $entry) {
            if ($latest === null || $entry->lastModified->greaterThan($latest)) {
                $latest = $entry->lastModified;
            }
        }

        return $latest ?? Carbon::parse((string) config('seo.default_lastmod'));
    }

    /**
     * Puts each URL on the site's own address, drops the ones the guard refuses and keeps the rest.
     *
     * @param  list<array{0: string, 1: CarbonInterface}>  $rows
     * @param  list<string>  $rejected
     * @return list<SitemapEntry>
     */
    private function admit(array $rows, array &$rejected): array
    {
        $entries = [];

        foreach ($rows as [$url, $date]) {
            $url = $this->canonicals->normalise($url);
            $reason = $this->guard->violation($url);

            if ($reason !== null) {
                $rejected[] = $url.' '.$reason;

                continue;
            }

            $entries[] = new SitemapEntry($url, $date);
        }

        return $entries;
    }
}
