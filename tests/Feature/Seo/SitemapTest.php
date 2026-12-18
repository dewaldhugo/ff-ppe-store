<?php

declare(strict_types=1);

use App\Domain\Catalogue\Urls\CategoryUrl;
use App\Domain\Seo\CanonicalUrl;
use App\Domain\Seo\SeoRobots;
use App\Domain\Seo\Sitemap\SitemapGuard;
use App\Models\StorefrontBrand;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Lunar\Models\Product;
use Tests\Support\SearchIndex;

const SITEMAP_NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';
const SITEMAP_BASE = 'https://frontlinesafetygear.com';

beforeEach(function (): void {
    SearchIndex::use();

    $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'seo-sitemaps-'.bin2hex(random_bytes(4));
    config()->set('seo.sitemap.directory', $this->directory);
    config()->set('app.url', SITEMAP_BASE);
});

afterEach(function (): void {
    File::deleteDirectory($this->directory);
});

/** Builds the fingerprints and the sitemap files, as the schedule does. */
function generateSitemaps(): void
{
    test()->artisan('seo:fingerprint')->assertSuccessful();
    test()->artisan('seo:sitemaps')->assertSuccessful();
}

/** Parsed XML of a file under the sitemap directory, validated against a schema. */
function sitemapDocument(string $file, string $schema): DOMDocument
{
    $document = new DOMDocument;
    $document->load(test()->directory.'/'.$file);

    libxml_use_internal_errors(true);
    $valid = $document->schemaValidate(base_path('tests/Fixtures/Seo/'.$schema));
    $errors = array_map(fn (LibXMLError $error): string => trim($error->message), libxml_get_errors());
    libxml_clear_errors();

    expect($errors)->toBe([])->and($valid)->toBeTrue();

    return $document;
}

/**
 * @return list<array{loc: string, lastmod: string}>
 */
function sitemapUrls(string $file): array
{
    $document = sitemapDocument($file, 'sitemap.xsd');
    $urls = [];

    foreach ($document->getElementsByTagNameNS(SITEMAP_NS, 'url') as $url) {
        $urls[] = [
            'loc' => $url->getElementsByTagNameNS(SITEMAP_NS, 'loc')->item(0)->textContent,
            'lastmod' => $url->getElementsByTagNameNS(SITEMAP_NS, 'lastmod')->item(0)?->textContent ?? '',
        ];
    }

    return $urls;
}

/**
 * @return array<string, string> child file => lastmod
 */
function sitemapIndex(): array
{
    $document = sitemapDocument('sitemap.xml', 'siteindex.xsd');
    $children = [];

    foreach ($document->getElementsByTagNameNS(SITEMAP_NS, 'sitemap') as $sitemap) {
        $loc = $sitemap->getElementsByTagNameNS(SITEMAP_NS, 'loc')->item(0)->textContent;
        $children[ltrim(substr($loc, strlen(SITEMAP_BASE)), '/')] = $sitemap->getElementsByTagNameNS(SITEMAP_NS, 'lastmod')->item(0)->textContent;
    }

    return $children;
}

function setProductStatus(Product $product, string $status): void
{
    // Straight to the table, like the import: a model save would push the change to the shared test search index.
    DB::table((new Product)->getTable())->where('id', $product->id)->update(['status' => $status]);
}

function allSitemapUrls(): array
{
    $all = [];

    foreach (array_keys(sitemapIndex()) as $file) {
        $all = [...$all, ...sitemapUrls($file)];
    }

    return $all;
}

it('writes a sitemap index naming the pages, shop, brands and products sitemaps', function (): void {
    generateSitemaps();

    $children = sitemapIndex();

    expect(array_keys($children))->toBe(['sitemaps/pages.xml', 'sitemaps/shop.xml', 'sitemaps/brands.xml', 'sitemaps/products-1.xml']);

    foreach ($children as $file => $lastmod) {
        expect(is_file($this->directory.'/'.$file))->toBeTrue();
    }
});

it('writes child sitemaps that are valid against the 0.9 schema, each URL with a loc and a W3C lastmod and nothing else', function (): void {
    generateSitemaps();

    foreach (array_keys(sitemapIndex()) as $file) {
        $urls = sitemapUrls($file);

        expect($urls)->not->toBeEmpty();

        foreach ($urls as $url) {
            expect($url['loc'])->toStartWith(SITEMAP_BASE)
                ->and($url['lastmod'])->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(Z|[+-]\d{2}:\d{2})$/');
        }

        $raw = (string) file_get_contents($this->directory.'/'.$file);

        expect($raw)->not->toContain('changefreq')->not->toContain('priority');
    }
});

it('lists the home page, the static pages, /shop, the categories, /brands, the brand pages and every published product', function (): void {
    generateSitemaps();

    $urls = array_column(allSitemapUrls(), 'loc');

    foreach (['', '/about', '/contact', '/privacy', '/shop', '/shop/safety-footwear', '/brands', '/brands/amblers'] as $path) {
        expect($urls)->toContain(SITEMAP_BASE.$path);
    }

    $published = Product::query()->where('status', 'published')->whereHas('defaultUrl')->with('defaultUrl')->get();

    expect($published)->not->toBeEmpty();

    foreach ($published as $product) {
        expect($urls)->toContain(SITEMAP_BASE.'/products/'.$product->defaultUrl->slug);
    }

    expect(array_column(sitemapUrls('sitemaps/products-1.xml'), 'loc'))->toHaveCount($published->count());
});

it('leaves out every noindexed, non-canonical or query string URL, whatever the account or cart or search', function (): void {
    generateSitemaps();

    $router = app('router');
    $seo = app(SeoRobots::class);

    foreach (array_column(allSitemapUrls(), 'loc') as $loc) {
        expect($loc)->not->toContain('?')->not->toContain('#')->not->toEndWith('/')
            ->and($loc)->toBe(mb_strtolower($loc));

        $name = $router->getRoutes()->match(Request::create($loc))->getName();

        expect($seo->routeIsIndexable($name))->toBeTrue("{$loc} is on a noindex route ({$name})");
    }

    $all = implode("\n", array_column(allSitemapUrls(), 'loc'));

    foreach (['/search', '/cart', '/checkout', '/account', '/login', '/register', '/compare', '/request-a-quote', '/favourites', '/admin'] as $path) {
        expect($all)->not->toContain($path);
    }
});

it('leaves a draft product out and puts it back when it is published', function (): void {
    $product = Product::query()->where('status', 'published')->whereHas('defaultUrl')->with('defaultUrl')->first();
    $url = SITEMAP_BASE.'/products/'.$product->defaultUrl->slug;

    setProductStatus($product, 'draft');
    generateSitemaps();

    expect(array_column(allSitemapUrls(), 'loc'))->not->toContain($url);

    setProductStatus($product, 'published');
    generateSitemaps();

    expect(array_column(allSitemapUrls(), 'loc'))->toContain($url);
});

it('dates each child sitemap in the index with the newest lastmod of its entries', function (): void {
    generateSitemaps();

    foreach (sitemapIndex() as $file => $lastmod) {
        $newest = collect(sitemapUrls($file))->map(fn (array $url): Carbon => Carbon::parse($url['lastmod']))->max();

        expect(Carbon::parse($lastmod)->equalTo($newest))->toBeTrue("{$file}: {$lastmod} is not the newest entry");
    }
});

it('dates a product from its content, a brand and a category from their newest product, and a static page from the config', function (): void {
    config()->set('seo.static_pages.about', '2026-03-04');

    // A product that sits in a shop category (not only a range) and has a brand.
    $product = Product::query()->where('status', 'published')->whereHas('defaultUrl')->whereNotNull('brand_id')
        ->with(['defaultUrl', 'collections', 'brand'])->get()
        ->first(fn (Product $candidate): bool => $candidate->collections->contains(fn ($collection): bool => app(CategoryUrl::class)->for($collection) !== null));

    expect($product)->not->toBeNull();

    generateSitemaps();

    // Pin one product to a known date; every other product stays older.
    DB::table('seo_fingerprints')->update(['content_modified_at' => '2026-01-01 00:00:00']);
    DB::table('seo_fingerprints')->where('fingerprintable_id', $product->id)->update(['content_modified_at' => '2026-06-15 09:30:00']);
    test()->artisan('seo:sitemaps')->assertSuccessful();

    $dates = collect(allSitemapUrls())->pluck('lastmod', 'loc');

    expect($dates[SITEMAP_BASE.'/products/'.$product->defaultUrl->slug])->toStartWith('2026-06-15T09:30:00')
        ->and($dates[SITEMAP_BASE.'/about'])->toStartWith('2026-03-04')
        // /shop is as new as its newest category, and a category with no product is dated from its creation (today).
        ->and(Carbon::parse($dates[SITEMAP_BASE.'/shop'])->greaterThanOrEqualTo(Carbon::parse('2026-06-15 09:30:00')))->toBeTrue();

    // The product's brand page is as new as the product; a brand without it is not.
    $brand = $product->brand;

    if ($brand !== null) {
        $slug = StorefrontBrand::query()->whereHas('members', fn ($q) => $q->where('lunar_brands.id', $brand->id))->value('slug');

        if ($slug !== null) {
            expect($dates[SITEMAP_BASE.'/brands/'.$slug])->toStartWith('2026-06-15');
        }
    }

    foreach ($product->collections as $collection) {
        $url = app(CategoryUrl::class)->for($collection);

        if ($url !== null) {
            expect($dates[app(CanonicalUrl::class)->normalise($url)])->toStartWith('2026-06-15');
        }
    }
});

it('does not date a product from updated_at', function (): void {
    generateSitemaps();
    $before = collect(allSitemapUrls())->pluck('lastmod', 'loc');

    // What the import does: every row touched.
    DB::table((new Product)->getTable())->update(['updated_at' => Carbon::now()->addDays(3)]);
    generateSitemaps();

    expect(collect(allSitemapUrls())->pluck('lastmod', 'loc')->all())->toBe($before->all());
});

it('splits the products into files of at most urls_per_file', function (): void {
    config()->set('seo.sitemap.urls_per_file', 5);
    generateSitemaps();

    $products = array_filter(array_keys(sitemapIndex()), fn (string $file): bool => str_starts_with($file, 'sitemaps/products-'));

    expect(count($products))->toBeGreaterThan(1);

    foreach ($products as $file) {
        expect(count(sitemapUrls($file)))->toBeLessThanOrEqual(5);
    }

    // A later run with room for them all removes the files it no longer needs.
    config()->set('seo.sitemap.urls_per_file', 10000);
    test()->artisan('seo:sitemaps')->assertSuccessful();

    expect(glob($this->directory.'/sitemaps/products-*.xml'))->toHaveCount(1)
        ->and(array_keys(sitemapIndex()))->toContain('sitemaps/products-1.xml')->not->toContain('sitemaps/products-2.xml');
});

it('writes through a temporary file and leaves none behind', function (): void {
    generateSitemaps();
    generateSitemaps();

    expect(glob($this->directory.'/{,sitemaps/}*.tmp', GLOB_BRACE))->toBe([]);
});

it('serves the files as XML and answers 404 for a file that was never written', function (): void {
    $this->get('/sitemap.xml')->assertNotFound();

    generateSitemaps();

    $response = $this->get('/sitemap.xml')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/xml')
        ->and(file_get_contents($this->directory.'/sitemap.xml'))->toContain('<sitemapindex');

    $this->get('/sitemaps/products-1.xml')->assertOk();
    $this->get('/sitemaps/pages.xml')->assertOk();
    $this->get('/sitemaps/nope.xml')->assertNotFound();
});

it('refuses to replace the sitemap when the build finds no products', function (): void {
    generateSitemaps();
    $before = file_get_contents($this->directory.'/sitemap.xml');

    DB::table((new Product)->getTable())->update(['status' => 'draft']);

    $this->artisan('seo:sitemaps')->assertFailed();

    expect(file_get_contents($this->directory.'/sitemap.xml'))->toBe($before);
});

describe('the guard', function (): void {
    it('admits a canonical, indexable URL', function (string $path): void {
        expect(app(SitemapGuard::class)->violation(SITEMAP_BASE.$path))->toBeNull();
    })->with(['', '/about', '/shop', '/shop/safety-footwear', '/brands', '/brands/amblers', '/products/safety-jogger-ligero']);

    it('refuses a URL that is noindexed, non-canonical or not a page', function (string $url, string $reason): void {
        expect(app(SitemapGuard::class)->violation($url))->toContain($reason);
    })->with([
        'search' => [SITEMAP_BASE.'/search', 'not indexable'],
        'cart' => [SITEMAP_BASE.'/cart', 'not indexable'],
        'account' => [SITEMAP_BASE.'/account/orders', 'not indexable'],
        'login' => [SITEMAP_BASE.'/login', 'not indexable'],
        'quote' => [SITEMAP_BASE.'/request-a-quote', 'not indexable'],
        'variant' => [SITEMAP_BASE.'/products/safety-jogger-ligero?colour=black', 'query string'],
        'page 2' => [SITEMAP_BASE.'/shop/safety-footwear?page=2', 'query string'],
        'trailing slash' => [SITEMAP_BASE.'/shop/', 'trailing slash'],
        'upper case' => [SITEMAP_BASE.'/Shop', 'not lower case'],
        'other host' => ['https://www.example.test/shop', 'not on the site address'],
        'no route' => [SITEMAP_BASE.'/no-such-page', 'matches no route'],
        'a redirect' => [SITEMAP_BASE.'/products', 'not indexable'],
    ]);

    it('knows every route a noindex rule names', function (): void {
        $names = collect(Route::getRoutes()->getRoutes())->map->getName()->filter()->all();

        foreach (config('seo.noindex_routes') as $pattern) {
            expect(collect($names)->contains(fn (string $name): bool => Str::is($pattern, $name)))
                ->toBeTrue("No route matches the noindex rule {$pattern}");
        }
    });
});
