<?php

declare(strict_types=1);

use App\Domain\Catalogue\Home\HeroImage;
use App\Domain\Catalogue\Home\HomeFeaturedProducts;
use App\Domain\Catalogue\Keys\CatalogueKeys;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Lunar\Models\Product;
use Lunar\Models\Url;
use Tests\Support\CatalogueFactory;
use Tests\Support\HomeSpotlights;
use Tests\Support\SearchIndex;

function heroSection(string $html): string
{
    preg_match('#<section[^>]*data-home-hero.*?</section>#s', $html, $hero);

    return $hero[0];
}

/** A real WebP on disk, so the hero can read its dimensions. */
function fakeHeroFile(): string
{
    if (! function_exists('imagewebp')) {
        test()->markTestSkipped('GD has no WebP support.');
    }

    $path = tempnam(sys_get_temp_dir(), 'hero').'.webp';
    $canvas = imagecreatetruecolor(1200, 900);
    imagewebp($canvas, $path);

    return $path;
}

it('hides the hero sub-heading on a phone and shows it from the sm breakpoint up', function (): void {
    $hero = heroSection($this->get(route('home'))->assertOk()->getContent());

    preg_match('#<p[^>]*data-hero-subheading[^>]*>(.*?)</p>#s', $hero, $sub);
    preg_match('#<p([^>]*)data-hero-subheading#', $hero, $attributes);

    expect($sub[1] ?? '')->toBe('EN-compliant safety footwear, head, eye, and hearing protection ready for immediate dispatch. Bulk trade pricing available.')
        ->and($attributes[1] ?? '')->toContain(' hidden ')
        ->and($attributes[1] ?? '')->toContain('sm:block');
});

it('makes the hero 20% taller on desktop and the heading 15% smaller on a phone', function (): void {
    $hero = heroSection($this->get(route('home'))->assertOk()->getContent());

    preg_match('#<section[^>]*data-home-hero#', $hero, $section);
    preg_match('#<h1[^>]*class="([^"]*)"#', $hero, $heading);

    // Tablet height is unchanged (33rem); from lg it is 33rem x 1.2 = 39.6rem.
    expect($section[0] ?? '')->toContain('sm:min-h-[33rem]')->toContain('lg:min-h-[39.6rem]')
        // Phone heading: 2.0625rem x 0.85 = 1.753rem. Tablet and desktop sizes are unchanged.
        ->and($heading[1] ?? '')->toContain('text-[2.17628rem]')
        ->toContain('sm:text-[3.07262rem]')
        ->toContain('lg:text-[3.414rem]')
        ->not->toContain('text-[2.15531rem]');
});

it('has the new hero copy, with one h1 and no placeholder text', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();
    $hero = heroSection($html);

    expect(substr_count($html, '<h1'))->toBe(1)
        // No eyebrow line above the heading.
        ->and($hero)->not->toContain('UK TRADE PPE SUPPLIER')
        ->and(preg_match('#data-hero-text[^>]*>\s*<h1#', $hero))->toBe(1)
        ->and($hero)->not->toContain('When safety slips')
        ->and($hero)->toContain('EN-compliant safety footwear, head, eye, and hearing protection ready for immediate dispatch. Bulk trade pricing available.')
        ->and($html)->not->toContain('Content coming soon.')
        ->and($html)->not->toContain('full size runs');
});

it('has the three Frontline hero headings in the config', function (): void {
    expect(config('homepage.hero_headings'))->toBe([
        'Designed for the People Who Keep Everything Moving.',
        'Trusted protection for every shift.',
        'Certified gear built for the toughest sites.',
    ]);
});

/** The hero heading text on one page load. */
function heroHeadingText(object $test): string
{
    preg_match('#<h1[^>]*data-hero-heading[^>]*>(.*?)</h1>#s', $test->get(route('home'))->assertOk()->getContent(), $heading);

    return html_entity_decode(trim($heading[1] ?? ''), ENT_QUOTES);
}

it('shows one of the configured headings as the h1, and all of them turn up over many loads', function (): void {
    $headings = config('homepage.hero_headings');
    $seen = [];

    // With three headings, the chance that 40 loads miss one is 3 x (2/3)^40, under one in a million.
    foreach (range(1, 40) as $load) {
        $text = heroHeadingText($this);

        expect($headings)->toContain($text);

        $seen[$text] = true;
    }

    expect(array_keys($seen))->toEqualCanonicalizing($headings);
});

it('shows the only heading when one is configured, and escapes it', function (): void {
    config()->set('homepage.hero_headings', ['Only <b>this</b> one']);

    $html = $this->get(route('home'))->assertOk()->getContent();

    expect(heroHeadingText($this))->toBe('Only <b>this</b> one')
        ->and($html)->toContain('Only &lt;b&gt;this&lt;/b&gt; one');
});

it('still renders one empty h1 when no heading is configured', function (): void {
    config()->set('homepage.hero_headings', []);

    $html = $this->get(route('home'))->assertOk()->getContent();

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and(heroHeadingText($this))->toBe('');
});

it('links the primary button to the shop and the secondary button to registration, with the same corner radius', function (): void {
    $hero = heroSection($this->get(route('home'))->getContent());

    expect($hero)->toMatch('#<a href="'.preg_quote(route('shop'), '#').'"[^>]*rounded-md[^>]*bg-brand-teal[^>]*text-white[^>]*>View all products</a>#')
        ->and($hero)->not->toMatch('#<a href="'.preg_quote(route('shop'), '#').'"[^>]*bg-white[^>]*>View all products</a>#')
        ->and($hero)->toMatch('#<a href="'.preg_quote(route('register'), '#').'"[^>]*rounded-md[^>]*border-brand-teal[^>]*>Open a trade account</a>#')
        ->and($hero)->not->toContain('rounded-full');
});

it('pins the View product button to the bottom of every card, so cards match in height with no price shown', function (string $page): void {
    // A guest sees no price, which is what used to leave the buttons floating.
    $html = $this->get($page === 'home' ? route('home') : route('category', 'safety-footwear'))->assertOk()->getContent();

    // Blade renders the attribute as data-view-product="data-view-product", so count the buttons, not the word.
    $cards = preg_match_all('#<span[^>]*data-view-product#', $html);

    expect($cards)->toBeGreaterThan(0)
        ->and(preg_match_all('#<div class="mt-auto flex flex-col">(?:\s|<!--.*?-->)*(?:<p[^>]*data-price.*?</p>(?:\s|<!--.*?-->)*)?(?:<form[^>]*data-compare-form.*?</form>(?:\s|<!--.*?-->)*)?<span[^>]*data-view-product#s', $html))->toBe($cards);
})->with(['home', 'listing']);

/** The video section only: the intro video beside the home intro text has its own player and files. */
function homeVideoSection(string $html): string
{
    preg_match('#<section[^>]*data-home-video.*?</section>#s', $html, $section);

    return $section[0] ?? '';
}

/** The first page of the video section: the two players that are shown when the page opens. */
function firstVideoPage(string $html): string
{
    preg_match('#<div[^>]*data-video-page(?=[\s>])[^>]*>.*?</div>#s', $html, $page);

    return $page[0] ?? '';
}

it('shows two videos side by side that do not autoplay, in the width of the container, above the buying guides', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-home-video.*?</section>#s', $html, $section);
    $first = firstVideoPage($html);
    preg_match_all('#<video[^>]*>#s', $first, $videos);
    preg_match('#<div[^>]*data-video-page(?=[\s>])[^>]*>#', $first, $grid);
    preg_match_all('#<source[^>]*\ssrc="([^"]+)"[^>]*type="video/mp4"#', $first, $sources);

    expect($section)->not->toBeEmpty()
        ->and($videos[0])->toHaveCount(2)
        ->and(substr_count($first, 'data-video-item'))->toBe(2)
        // Two different clips, both from the list.
        ->and(array_unique($sources[1]))->toHaveCount(2)
        ->and(array_map('html_entity_decode', $sources[1]))->each->toBeIn(array_column(config('homepage.videos'), 'src'))
        // Two columns from the medium breakpoint, one above the other on a phone.
        ->and($grid[0])->toContain('grid-cols-1')->toContain('md:grid-cols-2')
        // Nothing plays until the visitor presses play: no autoplay, and no muting either.
        ->and($section[0])->not->toMatch('/\sautoplay[\s>=]/')->not->toMatch('/\smuted[\s>=]/');

    foreach ($videos[0] as $video) {
        expect($video)->toMatch('/\splaysinline\s/')->toMatch('/\scontrols\s/')->toContain('w-full');
    }

    // The width of the page container (the same one as the sections around it), not the screen.
    expect($section[0])->toContain('max-w-7xl')
        // Below the Featured products and the Product Spotlight, above the buying guides.
        ->and(strpos($html, 'data-home-products'))->toBeLessThan(strpos($html, 'data-home-video'))
        ->and(strpos($html, 'data-home-video'))->toBeLessThan(strpos($html, 'data-home-guides'));
});

it('forces every player to the same 16:9 shape, so the two are always the same height', function (): void {
    $html = homeVideoSection($this->get(route('home'))->assertOk()->getContent());

    preg_match_all('#<video[^>]*>#s', $html, $videos);

    expect($videos[0])->not->toBeEmpty();

    foreach ($videos[0] as $video) {
        // A fixed ratio and black bars for a clip of another shape; never the clip's own height (h-auto).
        expect($video)->toContain('aspect-video')->toContain('w-full')->toContain('bg-brand-navy')->toContain('object-contain')
            ->not->toContain('h-auto');
    }
});

it('shows the frame one second in until the video is played, and has no poster image', function (): void {
    $html = homeVideoSection($this->get(route('home'))->assertOk()->getContent());

    preg_match_all('#<source[^>]*(?:\ssrc|\sdata-src)="([^"]+)"#', $html, $sources);

    expect($sources[1])->not->toBeEmpty()
        ->and($html)->not->toMatch('#<video[^>]*\sposter=#');

    foreach ($sources[1] as $source) {
        expect(html_entity_decode($source))->toEndWith('#t=1');
    }

    // Every address in the list has it, shown and held back alike, and so does one the list gives without it.
    foreach (array_merge(config('homepage.videos'), config('homepage.videos_held')) as $video) {
        expect($video['src'])->toEndWith('#t=1')->and($video)->not->toHaveKey('poster');
    }

    config(['homepage.videos' => [['label' => 'Plain', 'src' => 'https://frontline-footwear.com/shop/datasheets/PLAIN.mp4']]]);

    expect($this->get(route('home'))->getContent())->toContain('PLAIN.mp4#t=1');
});

it('pages through all the videos, two at a time, with previous and next arrows that need JavaScript', function (): void {
    $html = homeVideoSection($this->get(route('home'))->assertOk()->getContent());

    // Nine videos, two to a page: five pages, the last filled up from the start of the list.
    preg_match_all('#<div[^>]*data-video-page(?=[\s>])[^>]*>#', $html, $pages);
    preg_match('#<div[^>]*data-video-pager[^>]*>#', $html, $pager);
    preg_match('#<button[^>]*data-video-prev[^>]*>#', $html, $prev);
    preg_match('#<button[^>]*data-video-next[^>]*>#', $html, $next);
    preg_match('#data-video-position[^>]*>.*?</span>\s*/\s*(\d+)#s', $html, $total);

    expect($pages[0])->toHaveCount(5)
        ->and(substr_count($html, '<video'))->toBe(10)
        ->and($total[1])->toBe('5')
        // Hidden until Alpine starts, so without JavaScript there is just the first pair.
        ->and($pager[0])->toContain('x-cloak')
        ->and($prev[0])->toContain('aria-label="Previous videos"')->toContain('type="button"')->toContain('show(page - 1)')
        ->and($next[0])->toContain('aria-label="Next videos"')->toContain('type="button"')->toContain('show(page + 1)')
        // Only the first page is in reach when the page opens; the others are inert until the arrows slide them in.
        ->and($pages[0][0])->not->toContain(' inert')
        ->and($pages[0][1])->toContain(' inert')->toContain('x-bind:inert="page !== 1"');

    // The pages are a row inside a clipped viewport, and the arrows slide the row a page at a time.
    preg_match('#<div[^>]*data-video-viewport[^>]*>#', $html, $viewport);
    preg_match('#<div[^>]*data-video-track[^>]*>#', $html, $track);

    expect($viewport[0])->toContain('overflow-hidden')
        ->and($track[0])->toContain('flex')->toContain('transition-transform')->toContain('duration-500')->toContain('translateX(-')->toContain('page * 100')
        ->and($pages[0][0])->toContain('w-full')->toContain('shrink-0');

    // Every video of the list is on some page.
    preg_match_all('#data-video-label="([^"]+)"#', $html, $labels);

    expect(array_map('html_entity_decode', array_unique($labels[1])))->toEqualCanonicalizing(array_column(config('homepage.videos'), 'label'));
});

it('only gives the first pair its file address, so the page does not fetch nine videos', function (): void {
    $html = homeVideoSection($this->get(route('home'))->assertOk()->getContent());

    $first = firstVideoPage($html);

    expect(preg_match_all('#<source[^>]*\ssrc="#', $html))->toBe(2)
        ->and(preg_match_all('#<source[^>]*\sdata-src="#', $html))->toBe(8)
        ->and($first)->not->toContain('data-src=')
        ->and(preg_match_all('#<video[^>]*preload="none"#', $html))->toBe(8);

    // The arrows hand the address over when a page is first opened, and stop what is playing.
    expect($html)->toContain('source[data-src]')->toContain('s.src = s.dataset.src')->toContain('v.pause()');
});

it('shows no arrows and one wide video when the list has only one', function (): void {
    config(['homepage.videos' => [config('homepage.videos')[0]]]);

    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-home-video.*?</section>#s', $html, $section);

    expect(substr_count($section[0], '<video'))->toBe(1)
        ->and($section[0])->not->toContain('md:grid-cols-2')->not->toContain('data-video-pager');
});

it('has the nine footwear and technology videos, each a distinct https mp4 with a label', function (): void {
    $videos = config('homepage.videos');

    expect($videos)->toHaveCount(9)
        ->and(array_unique(array_column($videos, 'src')))->toHaveCount(9)
        ->and(array_unique(array_column($videos, 'label')))->toHaveCount(9);

    // The four held back (HomeContextTest) are the same kind of file.
    foreach (array_merge($videos, config('homepage.videos_held')) as $video) {
        expect($video['src'])->toStartWith('https://frontline-footwear.com/shop/datasheets/')
            ->and($video['src'])->toMatch('/\.mp4(#t=1)?$/')
            ->and($video['label'])->not->toBe('');
    }
});

it('shuffles the videos on a page load, so the first pair differs from page load to page load, and each one is from the list', function (): void {
    $labels = array_column(config('homepage.videos'), 'label');
    $seen = [];

    foreach (range(1, 60) as $ignored) {
        preg_match_all('#data-video-label="([^"]+)"#', firstVideoPage($this->get(route('home'))->assertOk()->getContent()), $m);

        expect($m[1])->toHaveCount(2);

        foreach ($m[1] as $label) {
            expect($labels)->toContain(html_entity_decode($label));
            $seen[$label] = true;
        }
    }

    expect(count($seen))->toBeGreaterThan(3);
});

it('gives a video loop and preload only when the list says so', function (): void {
    config(['homepage.videos' => [[
        'label' => 'CADOR colours that work',
        'src' => 'https://frontline-footwear.com/shop/datasheets/CADOR%20Colours%20that%20work.mp4#t=1',
        'loop' => true,
        'preload' => 'auto',
    ]]]);

    preg_match('#<video[^>]*>#s', homeVideoSection($this->get(route('home'))->getContent()), $with);

    expect($with[0])->toMatch('/\sloop\s/')
        ->and($with[0])->toContain('preload="auto"')
        ->and($with[0])->toContain('aria-label="CADOR colours that work"');

    config(['homepage.videos' => [['label' => 'Midsoles', 'src' => 'https://frontline-footwear.com/shop/datasheets/MIDSOLES_360p.mp4#t=1']]]);

    preg_match('#<video[^>]*>#s', homeVideoSection($this->get(route('home'))->getContent()), $without);

    expect($without[0])->not->toMatch('/\sloop\s/')->toContain('preload="metadata"');
});

it('shows no video section when the list is empty', function (): void {
    config(['homepage.videos' => []]);

    $this->get(route('home'))->assertOk()->assertDontSee('data-home-video', false);
});

it('shows both hero buttons on a phone', function (): void {
    $hero = heroSection($this->get(route('home'))->assertOk()->getContent());

    preg_match('#<a href="'.preg_quote(route('register'), '#').'"([^>]*)>Open a trade account</a>#', $hero, $second);
    preg_match('#<a href="'.preg_quote(route('shop'), '#').'"([^>]*)>View all products</a>#', $hero, $first);

    expect($second[1] ?? '')->not->toContain('hidden')
        ->and($first[1] ?? '')->not->toContain('hidden');
});

it('shows Open a trade account to guests only', function (): void {
    expect(heroSection($this->get(route('home'))->getContent()))->toContain('Open a trade account');

    $this->actingAs(User::factory()->create(), 'web');

    $hero = heroSection($this->get(route('home'))->assertOk()->getContent());

    expect($hero)->not->toContain('Open a trade account')
        ->and($hero)->toContain('View all products');
});

it('uses one of the eight hero-bg photos in the slideshow as the hero background, centred, under a 30% black layer', function (): void {
    foreach ([1, 2, 7, 8, 9, 10, 11, 12] as $n) {
        expect(is_file(public_path("images/hero-bg-{$n}.jpg")))->toBeTrue();
    }

    $seen = [];

    foreach (range(1, 40) as $ignored) {
        $hero = heroSection($this->get(route('home'))->getContent());

        expect($hero)->toMatch('#<img[^>]*src="'.preg_quote(asset('images/hero-bg-'), '#').'\d+\.jpg"[^>]*data-hero-bg#')
            ->and($hero)->toContain('alt=""')
            ->and($hero)->toContain('width="1920"')
            ->and($hero)->toContain('height="882"')
            ->and($hero)->toContain('object-cover object-center')
            ->and($hero)->not->toContain('object-[center_')
            ->and($hero)->toMatch('#<span[^>]*hero-scrim[^>]*absolute inset-0[^>]*data-hero-scrim#')
            ->and($hero)->not->toContain('data-hero-overlay')
            ->and($hero)->not->toContain('from-brand-navy/');

        // The first photo is the first <img> (the <source> before it is the phone photo).
        preg_match('#<img[^>]*src="[^"]*hero-bg-(\d+)\.jpg"[^>]*data-hero-bg#', $hero, $m);
        expect([1, 2, 7, 8, 9, 10, 11, 12])->toContain((int) $m[1]); // 3, 4, 5 and 6 are out of the slideshow
        $seen[$m[1]] = true;
    }

    // Random per page load: 40 loads showing a single image has odds of 8^-39.
    expect(count($seen))->toBeGreaterThan(1);
});

it('gives the text the full width when there is no hero image file', function (): void {
    app()->instance(HeroImage::class, new HeroImage(sys_get_temp_dir().'/no-such-hero.webp', fn (): string => 'https://example.test/hero.webp'));

    $hero = heroSection($this->get(route('home'))->getContent());

    expect($hero)->not->toContain('data-hero-image')
        ->and($hero)->not->toContain('md:grid-cols-2')
        ->and($hero)->toContain('data-hero-text');
});

it('shows the hero image in a second column from md up, after the text, with its size set', function (): void {
    $path = fakeHeroFile();
    app()->instance(HeroImage::class, new HeroImage($path, fn (): string => 'https://example.test/hero.webp'));

    $hero = heroSection($this->get(route('home'))->getContent());

    expect($hero)->toContain('md:grid-cols-2')
        ->and($hero)->toMatch('#<div class="hidden md:block" data-hero-image>#')
        ->and($hero)->toContain('src="https://example.test/hero.webp"')
        ->and($hero)->toContain('width="1200"')
        ->and($hero)->toContain('height="900"')
        ->and($hero)->toContain('alt=""')
        // The text comes first in the document, so it comes first on a phone.
        ->and(strpos($hero, 'data-hero-text'))->toBeLessThan(strpos($hero, 'data-hero-image'));

    unlink($path);
});

it('renders no image column when the built file has no URL', function (): void {
    $path = fakeHeroFile();
    app()->instance(HeroImage::class, new HeroImage($path, fn (): string => ''));

    expect(heroSection($this->get(route('home'))->getContent()))->not->toContain('data-hero-image');

    unlink($path);
});

it('registers resources/images with Vite so the hero is built', function (): void {
    expect((string) file_get_contents(resource_path('js/app.js')))->toContain('import.meta.glob')
        ->and(HeroImage::SOURCE)->toBe('resources/images/hero/hero.webp');
});

it('gives the primary button the deep teal with white text, and the accent button the bright teal with navy text, both meeting AA', function (): void {
    $button = (string) file_get_contents(resource_path('views/components/ui/button.blade.php'));

    expect($button)->toContain('bg-brand-teal text-white')->toContain('bg-brand-teal-bright text-brand-navy');
});

// The client supplied customer testimonials (HomeTestimonialsTest), so only a client logo wall is still not claimed.
it('claims no client logos on the home page', function (): void {
    $html = strtolower($this->get(route('home'))->getContent());

    expect($html)->not->toContain('trusted by')->and($html)->not->toContain('our clients');
});

function productPicksOf(string $html): string
{
    preg_match('#<section[^>]*data-home-products.*?</section>#s', $html, $section);

    return $section[0] ?? '';
}

it('replaces the shop by type tiles with a Featured products section of linked product cards', function (): void {
    $this->actingAs(User::factory()->create(), 'web'); // the cards show a price only to signed-in customers

    $html = $this->get(route('home'))->assertOk()->getContent();
    $section = productPicksOf($html);
    $cards = substr_count($section, 'data-home-product="data-home-product">');

    // (The "Shop by category" section has its own marker, data-home-categories: it is not the old tiles.)
    expect($html)->not->toContain('Shop by type')
        ->and($section)->toMatch('#<h2[^>]*id="home-products"[^>]*>Featured products</h2>#')
        ->and($cards)->toBeGreaterThan(0)
        ->and($cards)->toBeLessThanOrEqual(12);

    preg_match_all('#<li[^>]*data-home-product="data-home-product">.*?</li>#s', $section, $items);

    foreach ($items[0] as $item) {
        expect($item)->toContain('href="'.url('/products/')) // a product link, built from route('product')
            ->and($item)->toContain('loading="lazy"')
            ->and($item)->toContain('width="300"')
            ->and($item)->toContain('height="300"')
            ->and($item)->toContain('data-price');
    }
});

it('shows twelve products when the catalogue has at least twelve that can be shown', function (): void {
    $eligible = (new HomeFeaturedProducts)->pick(100)->count();

    $shown = substr_count(productPicksOf($this->get(route('home'))->getContent()), 'data-home-product="data-home-product">');

    expect($shown)->toBe(min(12, $eligible));
});

it('picks a different set of products from page load to page load', function (): void {
    $eligible = (new HomeFeaturedProducts)->pick(100)->count();

    if ($eligible <= 12) {
        $this->markTestSkipped('The fixture catalogue has twelve or fewer products to pick from.');
    }

    $sets = [];

    foreach (range(1, 25) as $ignored) {
        $sets[implode(',', (new HomeFeaturedProducts)->pick()->modelKeys())] = true;
    }

    expect(count($sets))->toBeGreaterThan(1);
});

it('only picks published products that have an image and a price', function (): void {
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $picks = new HomeFeaturedProducts;

    expect($picks->pick(100)->modelKeys())->toContain($product->id);

    $product->update(['status' => 'draft']);
    expect($picks->pick(100)->modelKeys())->not->toContain($product->id);

    $product->update(['status' => 'published']);
    $product->clearMediaCollection(config('lunar.media.collection'));
    expect($picks->pick(100)->modelKeys())->not->toContain($product->id);
});

it('shows the industry slider after the hero and the trust strip, with its heading', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    $hero = (int) strpos($html, 'data-home-hero');
    $industries = (int) strpos($html, 'data-home-industries');

    expect($industries)->toBeGreaterThan($hero)
        ->and($industries)->toBeGreaterThan((int) strpos($html, 'data-home-trust'))
        ->and($industries)->toBeLessThan((int) strpos($html, 'data-home-products'))
        ->and($html)->toContain('Workplace Protection Simplified')
        ->and($html)->toContain('aria-label="Industries we supply"')
        ->and(substr_count($html, '<h1'))->toBe(1);
});

it('only picks products from the Safety Footwear and PPE & Gear categories', function (): void {
    $allowed = collect(HomeFeaturedProducts::CATEGORIES)
        ->flatMap(fn (string $handle) => CatalogueKeys::collection($handle)->descendants->pluck('id')->push(CatalogueKeys::collection($handle)->id))
        ->all();

    $picks = (new HomeFeaturedProducts)->pick(100);

    expect($picks)->not->toBeEmpty();

    foreach ($picks as $product) {
        expect($product->collections->pluck('id')->intersect($allowed))->not->toBeEmpty();
    }
});

/**
 * Leaves exactly these products eligible for the home page: $footwear published, priced, imaged products
 * in Safety Footwear and $gear in PPE & Gear, and every other product a draft. The fixture catalogue is
 * too small to test the 4 + 4 pick, so these are made here.
 *
 * @return array{footwear: list<int>, gear: list<int>}
 */
function homePickCatalogue(int $footwear, int $gear): array
{
    Storage::fake('products');

    $image = imagecreatetruecolor(40, 40);
    ob_start();
    imagepng($image);
    $png = (string) ob_get_clean();

    $made = ['footwear' => [], 'gear' => []];

    foreach (['footwear' => [$footwear, 'safety-footwear'], 'gear' => [$gear, 'ppe-gear']] as $key => [$count, $handle]) {
        for ($i = 1; $i <= $count; $i++) {
            $product = CatalogueFactory::product("Pick {$key} {$i}", [['stock' => 5]], 'published', 5000);
            $product->collections()->attach(CatalogueKeys::collection($handle)->id, ['position' => 1]);
            $product->addMediaFromString($png)->usingFileName("{$key}-{$i}.png")->toMediaCollection(config('lunar.media.collection'));
            $made[$key][] = $product->id;
        }
    }

    Product::query()->whereNotIn('id', [...$made['footwear'], ...$made['gear']])->update(['status' => 'draft']);

    return $made;
}

it('shows six products from Safety Footwear and six from PPE & Gear, twelve in all, with none repeated', function (): void {
    $made = homePickCatalogue(footwear: 8, gear: 8);

    foreach (range(1, 25) as $ignored) {
        $pick = (new HomeFeaturedProducts)->pick();
        $keys = $pick->modelKeys();

        expect($pick)->toHaveCount(12)
            ->and($keys)->toBe(array_values(array_unique($keys)))
            ->and(count(array_intersect($keys, $made['footwear'])))->toBe(6)
            ->and(count(array_intersect($keys, $made['gear'])))->toBe(6);
    }
});

it('takes six from each category from different products over time', function (): void {
    $made = homePickCatalogue(footwear: 10, gear: 10);
    $footwearSeen = [];
    $gearSeen = [];

    foreach (range(1, 40) as $ignored) {
        $keys = (new HomeFeaturedProducts)->pick()->modelKeys();
        $footwearSeen = [...$footwearSeen, ...array_intersect($keys, $made['footwear'])];
        $gearSeen = [...$gearSeen, ...array_intersect($keys, $made['gear'])];
    }

    // Ten to choose from, six taken each time: over 40 loads more than six different ones appear.
    expect(count(array_unique($footwearSeen)))->toBeGreaterThan(6)
        ->and(count(array_unique($gearSeen)))->toBeGreaterThan(6);
});

it('shows the products in random order, so footwear does not always come first', function (): void {
    $made = homePickCatalogue(footwear: 4, gear: 4);
    $firstIsFootwear = [];
    $orders = [];

    foreach (range(1, 40) as $ignored) {
        $keys = (new HomeFeaturedProducts)->pick()->modelKeys();
        $firstIsFootwear[] = in_array($keys[0], $made['footwear'], true);
        $orders[implode(',', $keys)] = true;
    }

    // Always the same eight products (all there are), but both kinds lead the row at times and the order keeps changing.
    expect(array_unique($firstIsFootwear))->toHaveCount(2)
        ->and(count($orders))->toBeGreaterThan(5);
});

it('fills the gap from the other category when PPE & Gear has too few products', function (): void {
    $made = homePickCatalogue(footwear: 14, gear: 1);

    $keys = (new HomeFeaturedProducts)->pick()->modelKeys();

    // Six from footwear, the one gear product, and five more from footwear to fill the gap.
    expect($keys)->toHaveCount(12)
        ->and($keys)->toBe(array_values(array_unique($keys)))
        ->and(count(array_intersect($keys, $made['gear'])))->toBe(1)
        ->and(count(array_intersect($keys, $made['footwear'])))->toBe(11);
});

it('shows fewer than twelve, never padding, when the catalogue has fewer to show', function (): void {
    homePickCatalogue(footwear: 2, gear: 1);

    expect((new HomeFeaturedProducts)->pick())->toHaveCount(3);
});

it('shows each product once when it is in both categories', function (): void {
    $made = homePickCatalogue(footwear: 5, gear: 5);
    $shared = Product::query()->findOrFail($made['footwear'][0]);
    $shared->collections()->attach(CatalogueKeys::collection('ppe-gear')->id, ['position' => 2]);

    foreach (range(1, 20) as $ignored) {
        $keys = (new HomeFeaturedProducts)->pick()->modelKeys();

        expect($keys)->toBe(array_values(array_unique($keys)));
    }
});

it('leaves out a product that is in neither category, and takes one from PPE & Gear', function (): void {
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;
    $picks = new HomeFeaturedProducts;

    // Moved to Apparel: not eligible.
    $product->collections()->detach();
    $product->collections()->attach(CatalogueKeys::collection('apparel')->id, ['position' => 1]);

    expect($picks->pick(100)->modelKeys())->not->toContain($product->id);

    // Moved to a PPE & Gear sub-category: eligible.
    $product->collections()->detach();
    $product->collections()->attach(CatalogueKeys::collection('gloves')->id, ['position' => 1]);

    expect($picks->pick(100)->modelKeys())->toContain($product->id);
});

it('styles the industries heading like the others, 20% larger, with a left aligned intro', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    $start = (int) strpos($html, '[&_h2]:text-[1.6929rem]');
    // From the heading wrapper to the industries slider.
    // Up to where the next heading's own container opens ("Shop by industry").
    $end = (int) strrpos(substr($html, 0, (int) strpos($html, 'data-industries-heading', $start)), '<div');
    $block = substr($html, $start, $end - $start);

    expect($start)->toBeGreaterThan(0)
        ->and($block)->toContain('sm:[&_h2]:text-[2.11612rem]')
        ->and($block)->toContain('h-1 w-12') // the teal rule, like the other headings
        ->and($block)->toContain('text-[1.1286rem]')
        ->and($block)->not->toContain('text-center')
        ->and($block)->not->toContain('mx-auto');
});

it('puts the two paragraph intro under the industries heading and a teal band above the footer', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<section class="[^"]*"[^>]*data-home-service#', $html, $serviceClass);
    preg_match('#Workplace Protection Simplified</h2>.*?(<div[^>]*data-industries-intro[^>]*>)(.*?)</div>#s', $html, $introMatch);
    $intro = [1 => $introMatch[2] ?? ''];
    preg_match_all('#<p>(.*?)</p>#s', $intro[1], $paragraphs);

    // Fills the width of the container (no max-width cap).
    expect($introMatch[1] ?? '')->toContain('w-full')->not->toMatch('/max-w-/');

    // The intro is the client's two paragraphs, not a long heading.
    expect($paragraphs[1])->toHaveCount(2)
        ->and($paragraphs[1][0])->toStartWith('Behind every successful business is a workforce')->toContain('head-to-toe protection')
        ->and($paragraphs[1][1])->toStartWith('Through expert product guidance')->toEndWith('protecting their people.')
        ->and($intro[1])->not->toContain('<h3')->not->toContain('—')->not->toContain('–')
        ->and($serviceClass[0] ?? '')->toContain('bg-brand-teal')->not->toContain('bg-surface-muted');
});

it('fades through the eight hero photos in use every six seconds, starting at a random one', function (): void {
    $hero = heroSection($this->get(route('home'))->getContent());

    preg_match_all('#<img[^>]*data-hero-slide[^>]*>#s', $hero, $slides);

    expect($slides[0])->toHaveCount(8)
        ->and($hero)->toContain('data-hero-slides')
        ->and($hero)->toContain('data-interval="6000"')
        ->and($hero)->toContain('}, 6000);')
        ->and($hero)->not->toContain('prefers-reduced-motion');

    expect($hero)->not->toContain('hero-bg-3.jpg')
        ->and($hero)->not->toContain('hero-bg-4.jpg')
        ->and($hero)->not->toContain('hero-bg-5.jpg')
        ->and($hero)->not->toContain('hero-bg-6.jpg');

    // The first photo is in the page; the other seven wait in data-src until their turn.
    expect($slides[0][0])->toContain(' src="')->toContain('data-hero-bg')->toContain('data-state="current"');

    $files = [];

    foreach ($slides[0] as $i => $img) {
        preg_match('#(?:data-src|(?<![-\w])src)="[^"]*hero-bg-(\d+)\.jpg"#', $img, $m);
        $files[] = (int) $m[1];

        if ($i > 0) {
            expect($img)->not->toMatch('#(?<![-\w])src="#')->toContain('data-state="idle"');
        }
    }

    // Every photo once, in a fixed cycle that starts wherever the page began.
    expect(collect($files)->sort()->values()->all())->toBe([1, 2, 7, 8, 9, 10, 11, 12]);

    foreach ($files as $i => $n) {
        expect($files[($i + 1) % 8])->toBe([1 => 2, 2 => 7, 7 => 8, 8 => 9, 9 => 10, 10 => 11, 11 => 12, 12 => 1][$n]);
    }
});

it('shows a phone only hero-bg-9, with no rotation, and the two new photos only in the desktop slideshow', function (): void {
    $hero = heroSection($this->get(route('home'))->getContent());

    // The phone photo is the <source> of the first slide, in front of its <img>.
    preg_match('#<picture>\s*<source media="\(max-width: 639px\)" srcset="([^"]+)">\s*<img[^>]*data-hero-bg#', $hero, $picture);

    expect($picture[1] ?? '')->toBe(asset('images/hero-bg-9.jpg'))
        // Only that one <picture>: no other slide has a phone source, and none but the first has a src to load.
        ->and(substr_count($hero, '<picture>'))->toBe(1)
        ->and(substr_count($hero, 'media="(max-width: 639px)"'))->toBe(1)
        // The script rotates only from 640px up and stops below it.
        ->and($hero)->toContain("window.matchMedia('(min-width: 640px)')")
        ->and($hero)->toContain('stop()')
        ->and($hero)->toContain('start()')
        // The two new photos are in the slideshow and are real files at the same size as the others.
        ->and($hero)->toContain('hero-bg-11.jpg')
        ->and($hero)->toContain('hero-bg-12.jpg');

    foreach ([11, 12] as $n) {
        expect(getimagesize(public_path("images/hero-bg-{$n}.jpg")))->toMatchArray([0 => 1920, 1 => 882]);
    }
});

it('fades the incoming photo in over the previous one so the background never dips to navy', function (): void {
    $hero = heroSection($this->get(route('home'))->getContent());

    expect($hero)->toContain('data-[state=current]:z-10')
        ->and($hero)->toContain('data-[state=current]:duration-[1500ms]')
        ->and($hero)->toContain('data-[state=previous]:opacity-100')
        ->and($hero)->not->toContain('motion-reduce:');
});

it('has the client title and meta description on the home page, and other pages keep "Page | Store name"', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)->toContain('<title>Safety Footwear, Workwear &amp; PPE Supplier UK | Frontline Safety Gear</title>')
        ->and($html)->toContain('<meta name="description" content="UK and EU trade supplier of certified safety footwear, workwear and PPE. Trusted brands, competitive bulk pricing and fast nationwide dispatch for business buyers.">');

    expect($this->get(route('about'))->assertOk()->getContent())->toMatch('#<title>About[^<]* \| #');
});

it('gives the hero heading and sub-heading a soft text shadow, defined in the stylesheet', function (): void {
    $hero = heroSection($this->get(route('home'))->assertOk()->getContent());

    preg_match('#<h1([^>]*)data-hero-heading#', $hero, $heading);
    preg_match('#<p([^>]*)data-hero-subheading#', $hero, $sub);

    expect($heading[1] ?? '')->toContain('hero-text-shadow')
        ->and($sub[1] ?? '')->toContain('hero-text-shadow')
        ->and((string) file_get_contents(resource_path('css/app.css')))->toMatch('#\.hero-text-shadow\s*\{\s*text-shadow:#');
});

it('moves the hero text block (heading, sub-heading and buttons) down as one, from the sm breakpoint', function (): void {
    $hero = heroSection($this->get(route('home'))->assertOk()->getContent());

    preg_match('#<div[^>]*data-hero-text[^>]*>#', $hero, $block);

    expect($block[0] ?? '')->toContain('sm:translate-y-[3.3rem]')->not->toContain('lg:translate-y');

    // The heading, sub-heading and buttons are all inside that block.
    $inside = substr($hero, (int) strpos($hero, 'data-hero-text'));

    expect(strpos($inside, 'data-hero-heading'))->not->toBeFalse()
        ->and(strpos($inside, 'data-hero-subheading'))->not->toBeFalse()
        ->and(strpos($inside, 'View all products'))->not->toBeFalse();
});

it('wraps the hero heading at 60% of the available width from the sm breakpoint, and uses the full width on a phone', function (): void {
    $hero = heroSection($this->get(route('home'))->assertOk()->getContent());

    preg_match('#<h1([^>]*)data-hero-heading#', $hero, $heading);

    expect($heading[1] ?? '')->toContain('sm:max-w-[60%]')->not->toContain(' max-w-[60%]');
});

it('leaves space under the industry slider, before the health check band', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<div[^>]*data-home-industries[^>]*>#', $html, $open);

    expect($open[0] ?? '')->toContain('py-12')->toContain('sm:py-16');
});

it('shows the safety class as a badge in the top right of a homepage product picture, as on the listing cards', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-home-products.*?</section>#s', $html, $section);

    expect($section[0] ?? '')->toMatch('#<span class="[^"]*absolute right-2 top-2[^"]*bg-white[^"]*" data-card-class>[^<]+</span>#');
});

it('shows the featured products six to a row from lg, three on a tablet and two on a phone', function (): void {
    homePickCatalogue(footwear: 8, gear: 8);

    $picks = productPicksOf($this->get(route('home'))->assertOk()->getContent());

    preg_match('#<ul class="([^"]*)">#', $picks, $grid);
    preg_match_all('#<li class="([^"]*)" data-home-product="data-home-product">#', $picks, $cards);

    // All twelve are in the page and none is hidden: two rows of six from lg, four of three on a tablet, six of two on a phone.
    expect($grid[1])->toContain('grid-cols-2')->toContain('md:grid-cols-3')->toContain('lg:grid-cols-6')
        ->and($cards[1])->toHaveCount(12);

    foreach ($cards[1] as $class) {
        expect($class)->not->toContain('hidden');
    }
});

it('alternates white and tinted bands down the home page, so the sections can be told apart', function (): void {
    // The Spotlight (a tinted band) only exists while a campaign has a published product.
    HomeSpotlights::seed();

    $html = $this->get(route('home'))->assertOk()->getContent();

    $tinted = ['data-home-industries', 'data-home-brands', 'data-home-featured', 'data-home-guides'];
    $white = ['data-home-categories', 'data-home-products', 'data-home-video', 'data-home-testimonials'];

    foreach ($tinted as $marker) {
        preg_match('#<[a-z]+[^>]*'.$marker.'[^>]*>#s', $html, $tag);
        expect($tag[0] ?? '')->toContain('bg-surface-muted')->toContain('border-y')->toContain('border-border');
    }

    foreach ($white as $marker) {
        preg_match('#<[a-z]+[^>]*'.$marker.'[^>]*>#s', $html, $tag);
        expect($tag[0] ?? '')->not->toContain('bg-surface-muted');
    }
});

it('puts the compare and favourite icons on the card picture, shown on hover, instead of a Compare row under it', function (): void {
    $html = $this->get(route('category', 'safety-footwear'))->assertOk()->getContent();

    preg_match('#<li[^>]*>.*?</li>#s', substr($html, (int) strpos($html, 'data-testid="product-grid"')), $card);

    expect($card[0] ?? '')->toContain('data-card-actions')->toContain('card-actions')->toContain('data-compare-checkbox')
        ->and($card[0] ?? '')->not->toContain('>Compare<');

    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain('.group:hover .card-actions')->toContain('.group:focus-within .card-actions')->toContain('@media (hover: none)');
});

it('shows swatches on the home page picks, from the same card as the listings', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<section[^>]*data-home-products.*?</section>#s', $html, $section);

    expect(substr_count($section[0] ?? '', 'data-card-actions'))->toBe(substr_count($section[0] ?? '', 'data-home-product="data-home-product"'))
        ->and($section[0] ?? '')->toContain('data-swatches');
});

it('greys the listing out with placeholder cards while it loads', function (): void {
    $html = $this->get(route('category', 'safety-footwear'))->assertOk()->getContent();

    preg_match('#<div[^>]*data-product-skeletons[^>]*>#', $html, $skeletons);

    expect($skeletons[0] ?? '')->toContain('wire:loading.block.delay.short')->toContain('hidden')
        ->and(substr_count($html, 'data-product-skeleton>'))->toBe(10)
        ->and($html)->toContain('wire:loading.remove.delay.short')->toContain('data-listing-results');
});

it('fades the home sections up as they scroll into view, whatever the reduce motion setting says', function (): void {
    $js = (string) file_get_contents(resource_path('js/app.js'));
    $css = (string) file_get_contents(resource_path('css/app.css'));

    preg_match('#\.reveal \{.*?\n}\n\n\.reveal\.is-revealed \{.*?\n}#s', $css, $reveal);

    expect($js)->toContain('IntersectionObserver')->toContain("'is-revealed'")->toContain('data-home-')
        ->and($js)->not->toContain('prefers-reduced-motion')
        ->and($reveal[0] ?? '')->toContain('opacity: 0')->toContain('translateY')->not->toContain('prefers-reduced-motion');
});

it('shows the product count and an arrow on each category card', function (): void {
    SearchIndex::use();

    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<div[^>]*data-home-categories.*?</ul>#s', $html, $section);

    expect(substr_count($section[0] ?? '', 'data-category-arrow'))->toBe(5)
        ->and($section[0] ?? '')->toMatch('#data-category-count>[\d,]+ products?</p>#');
});

it('gives the card quick action icons a hover state and an on state that the template does not fight', function (): void {
    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain('.card-action:hover')->toContain("[data-on='true']")->toContain("[data-favourited='true']")
        ->and(file_get_contents(resource_path('views/components/storefront/compare-toggle.blade.php')))->not->toContain("'bg-brand-teal text-white'")
        ->and(file_get_contents(resource_path('views/components/storefront/favourite-button.blade.php')))->not->toContain("'bg-brand-teal text-white'");
});

it('turns the second hero button navy behind white text on hover', function (): void {
    $css = (string) file_get_contents(resource_path('css/app.css'));

    preg_match('#a\.hero-cta-scrim:hover\s*\{([^}]*)\}#', $css, $hover);

    expect($hover[1] ?? '')->toContain('background-color: var(--color-brand-navy)')->toContain('color: var(--color-white)');
});

it('offers the festive greeting as a dismissable pop-up that is remembered in the browser, not a banner in the page', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<div[^>]*data-home-seasonal-modal-overlay[^>]*>#s', $html, $overlay);

    expect($html)->not->toContain('data-home-seasonal-banner')
        ->and($overlay[0] ?? '')->toContain('fixed inset-0')->toContain('bg-black/75')->toContain('role="dialog"')->toContain('aria-modal="true"')
        ->and($overlay[0])->toContain('x-on:keydown.escape="close()"')->toContain('x-on:click.self="close()"')
        ->and($html)->toContain('localStorage.setItem(this.key')->toContain('! localStorage.getItem(this.key)')
        ->and($html)->toContain('aria-label="Close the greeting"')
        ->and($html)->toContain('border-4 border-white/90')
        ->and($html)->toContain('media="(min-width: 640px)"')
        ->and($html)->toContain(asset('images/home/seasonal/greetings-desktop.webp'))
        ->and($html)->toContain(asset('images/home/seasonal/greetings-mobile.webp'))
        ->and(public_path('images/home/seasonal/greetings-desktop.webp'))->toBeFile()
        ->and(public_path('images/home/seasonal/greetings-mobile.webp'))->toBeFile();
});
