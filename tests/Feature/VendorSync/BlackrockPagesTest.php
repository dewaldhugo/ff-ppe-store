<?php

declare(strict_types=1);

use App\Domain\VendorSync\Blackrock\BlackrockFootwear;
use App\Domain\VendorSync\Blackrock\BlackrockPage;
use App\Domain\VendorSync\Blackrock\BlackrockPageFetcher;
use App\Domain\VendorSync\Blackrock\BlackrockPageMatcher;
use App\Domain\VendorSync\Exceptions\SourceAborted;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Support\VendorSync;

/*
 * The Blackrock website pages: the parser, the page to product matcher, the snapshot fetcher and the rating reader. The pages in
 * tests/Fixtures/VendorSync/Blackrock/pages are trimmed copies of real product pages (the product block, the picture slider and
 * the video tag); no test ever calls the live site.
 */

function brpHtml(string $slug): string
{
    return (string) file_get_contents(VendorSync::fixture("Blackrock/pages/{$slug}.html"));
}

/** @return array<string, mixed> */
function brpPage(string $slug): array
{
    return BlackrockPage::parse(brpHtml($slug), "https://blackrockworkwear.com/product/{$slug}");
}

/**
 * Fakes the site: robots.txt, the sitemap with three product pages (one of them broken) and the page files. `$replace` swaps an
 * answer by its URL. A fake is registered once per test, so every change goes in here.
 *
 * @param  array<string, mixed>  $replace
 */
function brpFakeSite(array $replace = []): void
{
    $base = 'https://blackrockworkwear.com';
    $sitemap = '<?xml version="1.0"?><urlset>'
        .'<url><loc>'.$base.'/</loc></url><url><loc>'.$base.'/about-us</loc></url>'
        .'<url><loc>'.$base.'/product/carson-composite-safety-trainer</loc></url>'
        .'<url><loc>'.$base.'/product/long-sleeve-hi-vis-vest</loc></url>'
        .'<url><loc>'.$base.'/product/broken-page</loc></url>'
        .'<url><loc>https://elsewhere.example/product/not-ours</loc></url></urlset>';

    Http::fake(array_replace([
        $base.'/robots.txt' => Http::response("User-agent: *\nDisallow: /backend\nAllow: /product/\n"),
        $base.'/sitemap.xml' => Http::response($sitemap),
        $base.'/product/carson-composite-safety-trainer' => Http::response(brpHtml('carson-composite-safety-trainer')),
        $base.'/product/long-sleeve-hi-vis-vest' => Http::response(brpHtml('long-sleeve-hi-vis-vest')),
        $base.'/product/broken-page' => Http::response('Gone', 500),
        '*' => Http::response('', 404),
    ], $replace));
}

describe('the page parser', function (): void {
    it('reads a footwear page', function (): void {
        $page = brpPage('carson-composite-safety-trainer');

        expect($page['slug'])->toBe('carson-composite-safety-trainer')
            ->and($page['category'])->toBe('Footwear')
            ->and($page['title'])->toBe('Carson Composite Trainer')
            ->and($page['code'])->toBe('CF10')
            ->and($page['size_range'])->toBe('2 - 15')
            ->and($page['rating'])->toBe('EN20345 S3 SRC')
            ->and($page['description'])->toStartWith('The Carson composite safety trainer features a water resistant action nubuck upper')
            ->and($page['description'])->toContain('anti-static and fuel oil resistant.')
            ->and($page['description'])->not->toContain('Read More')
            ->and($page['bullets'])->toBe([
                'Water resistant leather upper',
                'Lightweight metal-free toe cap and protective midsole',
                'Dual density shock absorbent, anti-slip, anti-static and fuel oil resistant PU sole',
                'Energy absorbing heel reduces foot fatigue',
                'Safety rating EN20345 S3 SRC',
            ])
            ->and(array_column($page['features'], 'label'))->toBe([
                'Toe Cap', 'Protective Midsole', 'Fuel Oil Resistant', 'Slip Resistant', 'Energy Absorbing Heel', 'Metal Free', 'Water Resistant', 'Anti-static',
            ])
            ->and($page['features'][0]['icon'])->toStartWith('https://blackrockworkwear.com/storage/')
            ->and($page['images'])->toHaveCount(14)
            ->and($page['images'][0]['url'])->toStartWith('https://blackrockworkwear.com/storage/app/uploads/public/')
            ->and($page['video'])->toBe('https://blackrockworkwear.com/storage/app/uploads/public/601/816/276/601816276de5f527007961.mp4');
    });

    it('takes the specification sheet and not the declaration of conformity or the user information sheet', function (): void {
        expect(brpPage('carson-composite-safety-trainer')['spec_url'])->toBe('https://blackrockworkwear.com/storage/app/uploads/public/676/2e6/3ea/6762e63ea0180058071512.pdf');
    });

    it('has no video when the page has none', function (): void {
        expect(brpPage('long-sleeve-hi-vis-vest')['video'])->toBeNull();
    });

    it('reads a page with no product code, and one whose description is bare text', function (): void {
        $evo = brpPage('sustainable-evo-safety-trainer');
        $ears = brpPage('folding-ear-defender---packaged');

        expect($evo['code'])->toBeNull()
            ->and($evo['rating'])->toBe('EN20345:2022 S3S FO SR; EN IEC 61340-4-3:2018')
            ->and($ears['code'])->toBe('4210200')
            ->and($ears['description'])->toStartWith('Designed to fold to a compact size');
    });

    it('is null for a page that is not a product page', function (): void {
        expect(BlackrockPage::parse('<html><body><h1>Not found</h1></body></html>', 'https://blackrockworkwear.com/product/x'))->toBeNull();
    });
});

describe('the rating reader', function (): void {
    it('reads the class, the features and the standard of a rating line', function (string $rating, ?string $class, array $features, array $standards): void {
        expect(BlackrockFootwear::safetyClass($rating))->toBe($class)
            ->and(BlackrockFootwear::features($rating))->toBe($features)
            ->and(BlackrockFootwear::standards($rating))->toBe($standards);
    })->with([
        'a plain S3' => ['EN20345 S3 SRC', 'S3', ['SRC'], ['EN ISO 20345']],
        'a 2022 leather class' => ['EN20345:2022 S3L FO SR', 'S3L', ['FO', 'SR'], ['EN ISO 20345:2022']],
        'S1P written apart' => ['EN20345 S1-P SRC', 'S1P', ['SRC'], ['EN ISO 20345']],
        'SBP written apart' => ['EN20345 SB-P SRC', 'SBP', ['SRC'], ['EN ISO 20345']],
        'a leather S1P' => ['EN20345:2022 S1PL FO SR', 'S1PL', ['FO', 'SR'], ['EN ISO 20345:2022']],
        'an occupational boot' => ['EN20347 O3 WR FO HRO SRC', 'O3', ['WR', 'FO', 'HRO', 'SRC'], ['EN ISO 20347']],
        'a space in the standard' => ['EN 20345 S3 WR HRO SRC', 'S3', ['WR', 'HRO', 'SRC'], ['EN ISO 20345']],
        'no standard named' => ['S3 WR HRO SRC', 'S3', ['WR', 'HRO', 'SRC'], []],
        'a scuff cap and a second standard' => ['EN20345:2022 S7S SC HRO FO SR; EN IEC 61340-4-3:2018', 'S7S', ['SC', 'HRO', 'FO', 'SR'], ['EN ISO 20345:2022']],
        'not footwear' => ['EN388 4.X.4.2.D EN21420', null, [], []],
        'nothing' => ['', null, [], []],
    ]);

    it('drops a bare SR when the rating gives a slip resistance class', function (): void {
        expect(BlackrockFootwear::withoutRedundantSlip(['SRC', 'SR', 'FO']))->toBe(['SRC', 'FO'])
            ->and(BlackrockFootwear::withoutRedundantSlip(['SR', 'FO']))->toBe(['SR', 'FO']);
    });

    it('reads the toe cap only from words that state it', function (): void {
        expect(BlackrockFootwear::toecap('Lightweight metal-free toe cap and protective midsole'))->toBe('Composite')
            ->and(BlackrockFootwear::toecap('A metal free sole'))->toBeNull()
            ->and(BlackrockFootwear::toecap('both toe cap and midsole protection made from lightweight, metal free composite material'))->toBe('Composite')
            ->and(BlackrockFootwear::toecap('A steel toe cap'))->toBe('Steel')
            ->and(BlackrockFootwear::toecap('An aluminium toe cap'))->toBe('Aluminium')
            ->and(BlackrockFootwear::toecap('A tough boot'))->toBeNull();
    });
});

describe('the page matcher', function (): void {
    beforeEach(function (): void {
        $this->pages = [
            'carson-composite-safety-trainer' => ['slug' => 'carson-composite-safety-trainer', 'title' => 'Carson Composite Trainer', 'code' => 'CF10'],
            'clayton-safety-trainer' => ['slug' => 'clayton-safety-trainer', 'title' => 'Clayton Safety Trainer', 'code' => 'CF101'],
            'glide-trainer' => ['slug' => 'glide-trainer', 'title' => 'Glide ESD Safety Trainer', 'code' => 'CF41'],
            'economy-disposable-coverall' => ['slug' => 'economy-disposable-coverall', 'title' => 'Economy Disposable Coverall', 'code' => 'FFJEC'],
            'sustainable-evo-safety-trainer' => ['slug' => 'sustainable-evo-safety-trainer', 'title' => 'Sustainable Evo Safety Trainer', 'code' => null],
            'mystery-boot' => ['slug' => 'mystery-boot', 'title' => 'Mystery Boot', 'code' => 'CF41'],
        ];
    });

    it('finds the page whose code starts the SKUs, and the page that covers most of them wins', function (): void {
        $match = (new BlackrockPageMatcher($this->pages))->match('carson-composite-trainer', 'Carson Composite Trainer', ['CF1002', 'CF1003', 'CF1004']);

        expect($match['by'])->toBe('code')->and($match['page']['slug'])->toBe('carson-composite-safety-trainer')->and($match['issue'])->toBeNull();
    });

    it('does not take a code that is the front of a longer code', function (): void {
        // CF10208 is CF102 and a size, not CF10 and 208.
        $match = (new BlackrockPageMatcher(['carson' => $this->pages['carson-composite-safety-trainer']]))->match('clayton', 'Clayton Composite Hiker', ['CF10208', 'CF10209']);

        expect($match['page'])->toBeNull()->and($match['issue'])->toBeNull();
    });

    it('lets a garment size follow the code', function (): void {
        $match = (new BlackrockPageMatcher($this->pages))->match('economy-disposable-coverall', 'Economy Disposable Coverall', ['FFJECM', 'FFJECL', 'FFJECXL', 'FFJECXXL']);

        expect($match['by'])->toBe('code')->and($match['page']['slug'])->toBe('economy-disposable-coverall');
    });

    it('reports a code whose page has a name with nothing in common with the product, and enriches nothing', function (): void {
        $match = (new BlackrockPageMatcher(['x' => $this->pages['clayton-safety-trainer']]))->match('dover-trainer', 'Dover Trainer', ['CF10101']);

        expect($match['page'])->toBeNull()->and($match['issue'])->toContain('has nothing in common');
    });

    it('reports two pages whose codes fit equally', function (): void {
        $match = (new BlackrockPageMatcher($this->pages))->match('glide-trainer', 'Glide Trainer', ['CF4103', 'CF4104']);

        expect($match['page'])->toBeNull()->and($match['issue'])->toContain('fits equally');
    });

    it('matches a page with no code by its exact name only', function (): void {
        $matcher = new BlackrockPageMatcher($this->pages);

        expect($matcher->match('evo', 'Sustainable Evo Safety Trainer', ['SE01'])['by'])->toBe('name')
            ->and($matcher->match('evo', 'Sustainable Evo Trainer', ['SE01'])['page'])->toBeNull();
    });

    it('does not match by name a page that states a code none of the SKUs start with', function (): void {
        $match = (new BlackrockPageMatcher($this->pages))->match('economy', 'Economy Disposable Coverall', ['ZZ01']);

        expect($match['page'])->toBeNull()->and($match['issue'])->toContain('fits none of the SKUs');
    });

    it('uses an override, or none when the override is false', function (): void {
        $matcher = new BlackrockPageMatcher($this->pages, ['evo' => 'sustainable-evo-safety-trainer', 'carson' => false, 'lost' => 'gone']);

        expect($matcher->match('evo', 'Anything', ['X1'])['by'])->toBe('override')
            ->and($matcher->match('carson', 'Carson Composite Trainer', ['CF1002']))->toBe(['page' => null, 'by' => null, 'issue' => null])
            ->and($matcher->match('lost', 'Lost', ['X1'])['issue'])->toContain("'gone', which is not in the snapshot");
    });

    it('says nothing when no page is near', function (): void {
        expect((new BlackrockPageMatcher($this->pages))->match('x', 'Unknown Thing', ['ZZ01']))->toBe(['page' => null, 'by' => null, 'issue' => null]);
    });
});

describe('the snapshot command', function (): void {
    beforeEach(function (): void {
        $this->web = VendorSync::path('blackrock-web');
        File::deleteDirectory($this->web);
        config()->set('vendorsync.blackrock.web.path', $this->web);
        config()->set('vendorsync.blackrock.web.throttle_ms', 0);
    });

    it('saves each product page of the sitemap as a file, reports the one that fails and leaves the rest', function (): void {
        brpFakeSite();

        $this->artisan('vendorsync:blackrock-pages')
            ->expectsOutputToContain('3 product page(s) in the sitemap: 2 saved, 0 already saved and kept, 1 failed.')
            ->assertSuccessful();

        $saved = json_decode((string) file_get_contents($this->web.DIRECTORY_SEPARATOR.'carson-composite-safety-trainer.json'), true);

        expect(glob($this->web.DIRECTORY_SEPARATOR.'*.json'))->toHaveCount(2)
            ->and($saved['title'])->toBe('Carson Composite Trainer')
            ->and($saved['code'])->toBe('CF10')
            ->and($saved)->toHaveKey('fetched_at');
    });

    it('sends the configured user agent and fetches only the site\'s own product pages', function (): void {
        brpFakeSite();

        $this->artisan('vendorsync:blackrock-pages')->assertSuccessful();

        Http::assertSent(fn ($request): bool => $request->hasHeader('User-Agent', 'CatalogueSync/1.0'));
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'elsewhere.example') || str_ends_with($request->url(), '/about-us'));
    });

    it('fetches a page once, and again only with --refresh', function (): void {
        brpFakeSite();

        $this->artisan('vendorsync:blackrock-pages')->assertSuccessful();
        Http::assertSentCount(5);

        $this->artisan('vendorsync:blackrock-pages')->expectsOutputToContain('2 already saved and kept')->assertSuccessful();

        $this->artisan('vendorsync:blackrock-pages', ['--refresh' => true])->expectsOutputToContain('2 saved, 0 already saved')->assertSuccessful();
    });

    it('stops at --limit', function (): void {
        brpFakeSite();

        $this->artisan('vendorsync:blackrock-pages', ['--limit' => 1])->expectsOutputToContain('1 saved')->assertSuccessful();

        expect(glob($this->web.DIRECTORY_SEPARATOR.'*.json'))->toHaveCount(1);
    });

    it('does not fetch the site when robots.txt forbids the product pages', function (): void {
        brpFakeSite(['https://blackrockworkwear.com/robots.txt' => Http::response("User-agent: *\nDisallow: /product/\n")]);

        $this->artisan('vendorsync:blackrock-pages')->expectsOutputToContain('does not allow the product pages')->assertFailed();

        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'sitemap'));
    });

    it('aborts when the sitemap lists no product page', function (): void {
        brpFakeSite(['https://blackrockworkwear.com/sitemap.xml' => Http::response('<urlset><url><loc>https://blackrockworkwear.com/about-us</loc></url></urlset>')]);

        expect(fn () => app(BlackrockPageFetcher::class)->run())->toThrow(SourceAborted::class, 'lists no product pages');
    });
});
