<?php

declare(strict_types=1);

use App\Domain\Catalogue\Menu\CategoryMenu;
use App\Domain\Catalogue\Menu\MenuPanel;
use App\Models\User;
use Tests\Support\SeoEnvironment;

beforeEach(function (): void {
    // Placeholders, so the shell has no tel: or mailto: links whatever this machine's .env says.
    config()->set('store.phone', 'TBC');
    config()->set('store.email', 'TBC');
});

/** Policy pages (tests/Feature/Storefront/LegalPagesTest.php): route name => URI. */
const POLICY_PAGES = ['terms' => '/terms', 'privacy' => '/privacy', 'cookies' => '/cookies', 'accessibility' => '/accessibility', 'returns' => '/returns', 'delivery' => '/delivery'];

it('has a named route for every page', function (string $name, string $uri): void {
    expect(route($name, absolute: false))->toBe($uri);
})->with(array_merge(
    [['home', '/'], ['shop', '/shop'], ['register', '/register'], ['login', '/login'], ['account', '/account'], ['cart', '/cart'], ['checkout', '/checkout']],
    array_map(fn (string $name, string $uri): array => [$name, $uri], array_keys(POLICY_PAGES), POLICY_PAGES),
));

it('keeps every page out of search engines outside production', function (array $route): void {
    $this->get(route(...$route))->assertOk()->assertSee(SeoEnvironment::NOINDEX_NOFOLLOW, false);
})->with([
    [['home']], [['shop']], [['category', 'safety-footwear']], [['product', 'safety-jogger-ligero']],
    [['search', ['q' => 'boots']]], [['about']], [['privacy']],
]);

it('lets search engines index the real pages in production', function (array $route): void {
    SeoEnvironment::production();

    $this->get(route(...$route))->assertOk()->assertSee(SeoEnvironment::INDEX, false)->assertDontSee('noindex', false);
})->with([
    [['home']], [['shop']], [['category', 'safety-footwear']], [['product', 'safety-jogger-ligero']], [['about']], [['privacy']],
]);

it('decides robots from the environment alone: no setting or view can switch it', function (): void {
    expect(config('store.noindex'))->toBeNull()
        ->and((string) file_get_contents(base_path('.env.example')))->not->toContain('NOINDEX')
        ->and((string) file_get_contents(base_path('.env.production.example')))->not->toContain('NOINDEX')
        // The home page leaves it to App\Domain\Seo: no view sets noindex for it.
        ->and((string) file_get_contents(resource_path('views/home.blade.php')))->not->toContain('noindex');
});

it('has a Launch checklist in CLAUDE.md with the three launch tasks', function (): void {
    $claude = (string) file_get_contents(base_path('CLAUDE.md'));

    expect($claude)->toContain('## Launch checklist')
        ->and($claude)->toContain('Lift noindex')
        ->and($claude)->toContain('chip returns products on real data')
        ->and($claude)->toContain('Confirm the trust strip claims with the client');
});

it('renders the existing listing and product pages inside the new layout', function (): void {
    $this->actingAs(User::factory()->create(), 'web'); // add to cart is for signed-in customers

    $this->get(route('category', 'safety-footwear'))
        ->assertOk()
        ->assertSee('<nav aria-label="Main"', false)
        ->assertSee('data-copyright', false)
        ->assertSee('data-testid="product-grid"', false);

    $this->get(route('product', 'safety-jogger-ligero'))
        ->assertOk()
        ->assertSee('<footer', false)
        ->assertSee('data-gallery-main', false)
        ->assertSee('data-add-to-cart', false);
});

it('uses route names for every link in the header and footer', function (): void {
    $html = $this->get(route('shop'))->getContent();

    preg_match_all('#<(?:header|footer).*?</(?:header|footer)>#s', $html, $shell);
    // (An Alpine binding such as x-bind:href is not a link on the page.)
    preg_match_all('~(?<![:\w-])href="([^"#]+)"~', implode('', $shell[0]), $hrefs);

    $known = collect(['home', 'shop', 'brands', 'about', 'contact', 'login', 'register', 'account', 'cart', 'checkout', 'terms', 'privacy', 'cookies', 'returns', 'delivery', 'accessibility', 'search', 'size-guide', 'technical-features', 'wear-trials', 'videos', 'unsubscribe', 'careers', 'tiger-grip'])
        ->map(fn (string $name): string => route($name));

    $categories = collect(app(CategoryMenu::class)->tree())
        ->flatMap(fn (array $category): array => [$category['url'], ...array_column($category['children'], 'url')]);

    // The Products menu panel links to a filtered category (Shop by standard) and to the brands it names.
    $standards = [...array_column(app(MenuPanel::class)->standards(), 'url'), ...array_column(app(MenuPanel::class)->brands(), 'url')];

    foreach (array_unique($hrefs[1]) as $href) {
        expect($known->merge($categories)->merge($standards)->contains($href))->toBeTrue("Unexpected link in the shell: {$href}");
    }
});

it('serves the size guide at /size-guide in the standard layout', function (): void {
    expect(route('size-guide', [], false))->toBe('/size-guide');

    $html = $this->get(route('size-guide'))->assertOk()->getContent();

    expect($html)->toContain('Size Guide')
        ->and($html)->toContain('<title>Safety Footwear &amp; Workwear Size Guide | ')
        ->and($html)->toContain('id="main"');
});

it('serves the technical features page at /technical-features in the standard layout', function (): void {
    expect(route('technical-features', [], false))->toBe('/technical-features');

    $html = $this->get(route('technical-features'))->assertOk()->getContent();

    expect($html)->toContain('<title>Safety Footwear Features Explained | ')
        ->and($html)->toContain('id="main"')
        ->and($html)->toContain('Technical features</h1>');
});

it('gives the size guide and technical features the same h1 and divider as the other pages', function (): void {
    $placeholder = $this->get(route('about'))->assertOk()->getContent();
    preg_match('#<h1[^>]*class="([^"]*)"#', $placeholder, $standard);

    foreach (['size-guide', 'technical-features'] as $name) {
        $html = $this->get(route($name))->assertOk()->getContent();

        expect(substr_count($html, '<h1'))->toBe(1)
            ->and($html)->toMatch('#<h1[^>]*class="'.preg_quote($standard[1], '#').'"[^>]*>[^<]+</h1>\s*<div aria-hidden="true" class="[^"]*bg-brand-teal#');
    }
});

it('gives the main menu a teal bar and its products panel a light grey background', function (): void {
    $html = $this->get(route('about'))->assertOk()->getContent();

    expect($html)->toMatch('#<nav aria-label="Main"[^>]*bg-brand-teal(?![-\w])#')->not->toMatch('#<nav aria-label="Main"[^>]*bg-surface-nav#')
        ->and($html)->toMatch('#id="products-menu"[^>]*bg-surface-nav#');
});

it('marks the current page in the main menu with an amber underline, and no other', function (): void {
    $nav = fn (string $route, string|array $params = []): string => (function (string $html): string {
        preg_match('#<nav aria-label="Main".*?</nav>#s', $html, $m);

        return $m[0];
    })($this->get(route($route, $params))->assertOk()->getContent());

    // Products has a button (with JavaScript) and a link (without), so the labels are de-duplicated.
    $current = fn (string $nav): array => array_values(array_unique(array_map(
        fn (array $link): string => trim(strip_tags($link[0])),
        (preg_match_all('#<(?:a|button)[^>]*(?<![:\w-])border-brand-orange(?![\w-])[^>]*>.*?</(?:a|button)>#s', $nav, $m, PREG_SET_ORDER) ? $m : []),
    )));

    // The size guide and technical features are in the Tools menu beside the search, not in this bar: nothing here is current.
    expect($current($nav('size-guide')))->toBe([])
        ->and($current($nav('technical-features')))->toBe([])
        ->and($current($nav('home')))->toBe(['Home'])
        ->and($current($nav('shop')))->toBe(['Products'])
        ->and($current($nav('category', 'safety-footwear')))->toBe(['Products']);
});

it('marks the current page in the mobile menu too', function (): void {
    $html = $this->get(route('technical-features'))->assertOk()->getContent();

    preg_match('#id="mobile-menu".*?</nav>#s', $html, $drawer);

    expect($drawer[0])->toMatch('#<a href="'.preg_quote(route('technical-features'), '#').'" class="[^"]*text-brand-blue[^"]*"\s*aria-current="page"\s*>#')
        ->and(substr_count($drawer[0], 'aria-current="page"'))->toBe(1);
});

it('shows a View product button on every card in the home page picks and in category listings', function (): void {
    preg_match('#<section[^>]*data-home-products.*?</section>#s', $this->get(route('home'))->assertOk()->getContent(), $picks);
    $home = $picks[0] ?? '';
    $listing = $this->get(route('category', 'safety-footwear'))->assertOk()->getContent();

    preg_match('#<ul[^>]*data-testid="product-grid".*?</ul>#s', $listing, $grid);

    foreach ([$home, $grid[0]] as $html) {
        $cards = substr_count($html, '<li');

        expect($cards)->toBeGreaterThan(0)
            ->and(substr_count($html, 'View product</span>'))->toBe($cards)
            // Decoration over the stretched card link, so it is not a second link or tab stop.
            ->and($html)->toContain('<span aria-hidden="true" class="inline-flex ');
    }
});

it('uses the standard page heading on category listings', function (): void {
    $html = $this->get(route('category', 'safety-footwear'))->assertOk()->getContent();

    preg_match('#<h1[^>]*class="([^"]*)"#', $this->get(route('about'))->getContent(), $standard);

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toMatch('#<h1[^>]*class="'.preg_quote($standard[1], '#').'"[^>]*>Safety Footwear</h1>\s*(?:<!--.*?-->\s*)*<div aria-hidden="true" class="[^"]*bg-brand-teal#s');
});

it('links to technical features straight after the size guide beside the search and in the mobile menu', function (): void {
    $html = $this->get(route('about'))->assertOk()->getContent();

    preg_match('#<header.*?</header>#s', $html, $header);
    preg_match_all('#<a\s+href="([^"]+)"[^>]*data-tool-link#', $header[0], $beside);
    preg_match('#<ul[^>]*data-drawer-tools.*?</ul>#s', $header[0], $drawer);
    preg_match_all('#<a href="([^"]+)"#', $drawer[0], $mobile);

    // The Tools links beside the search, then the mobile menu: each lists the size guide first.
    $tools = [route('size-guide'), route('technical-features'), config('store.ppe_health_check_url')];

    expect($beside[1])->toBe($tools)
        // The mobile group is Services and Knowledge: the same links with Videos and Wear Trials among them.
        ->and($mobile[1])->toBe([route('size-guide'), route('technical-features'), route('videos'), config('store.ppe_health_check_url'), route('wear-trials')]);

    preg_match('#<footer.*?</footer>#s', $html, $footer);

    expect($footer[0])->toMatch('#href="'.preg_quote(route('size-guide'), '#').'"[^>]*>Size Guide</a></li>\s*<li><a href="'.preg_quote(route('technical-features'), '#').'"[^>]*>Technical Features</a>#');
});

it('links to the size guide from the Tools links beside the search and the footer, and not from the main menu bar', function (): void {
    $html = $this->get(route('about'))->assertOk()->getContent();

    preg_match('#<nav aria-label="Main".*?</nav>#s', $html, $nav);
    preg_match('#<ul[^>]*data-tools-menu.*?</ul>#s', $html, $tools);
    preg_match('#<footer.*?</footer>#s', $html, $footer);

    expect($nav[0])->not->toContain('href="'.route('size-guide').'"')->not->toContain('href="'.route('technical-features').'"')
        ->and($tools[0])->toContain('href="'.route('size-guide').'"')
        ->and($footer[0])->toContain('href="'.route('size-guide').'"')
        ->and($html)->toContain('>Size Guide<');
});

it('gives every table on the footwear and workwear tabs the same column widths', function (): void {
    $html = $this->get(route('size-guide'))->assertOk()->getContent();

    foreach (['panel-shoes' => 'panel-workwear', 'panel-workwear' => 'panel-gloves'] as $from => $to) {
        $panel = substr($html, (int) strpos($html, 'id="'.$from.'"'), (int) strpos($html, 'id="'.$to.'"') - (int) strpos($html, 'id="'.$from.'"'));

        preg_match_all('#<colgroup><col style="width: ([\d.]+)rem"><col span="\d+" style="width: ([\d.]+)rem"></colgroup>#', $panel, $groups, PREG_SET_ORDER);

        expect($groups)->toHaveCount(substr_count($panel, '<table'))
            ->and(array_unique(array_column($groups, 1)))->toHaveCount(1)
            ->and(array_unique(array_column($groups, 2)))->toHaveCount(1);
    }
});

it('shows the glove diagram beside the glove table', function (): void {
    $html = $this->get(route('size-guide'))->assertOk()->getContent();

    expect($html)->toContain('alt="Glove diagram:')
        ->and($html)->toContain('lg:items-end');
});
