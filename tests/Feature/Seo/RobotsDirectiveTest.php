<?php

declare(strict_types=1);

use App\Domain\Seo\SeoRobots;
use App\Models\User;
use Tests\Support\SearchIndex;
use Tests\Support\SeoEnvironment;

beforeEach(function (): void {
    SearchIndex::use();
    config()->set('store.require_email_verification', false);
    // The fixture catalogue is too small for a second page of 40: one product a page gives it several.
    config()->set('store.listing_per_page', 1);
});

/** Pages that belong in search results: [route name, parameters, query string]. */
dataset('indexable pages', [
    'home' => [['home'], ''],
    'about' => [['about'], ''],
    'contact' => [['contact'], ''],
    'privacy' => [['privacy'], ''],
    'shop' => [['shop'], ''],
    'shop?page=3' => [['shop'], '?page=3'],
    'category' => [['category', 'safety-footwear'], ''],
    'category page 2' => [['category', 'safety-footwear'], '?page=2'],
    'category filtered' => [['category', 'safety-footwear'], '?in_stock=1&sort=price-asc'],
    'brands' => [['brands'], ''],
    'brands?page=2' => [['brands'], '?page=2'],
    'brand' => [['brands.show', 'amblers'], ''],
    'brand page 2' => [['brands.show', 'amblers'], '?page=2'],
    'product' => [['product', 'safety-jogger-ligero'], ''],
    'product colour variant' => [['product', 'safety-jogger-ligero'], '?colour=black'],
]);

/** Pages that must stay out of search results but whose links may be followed. */
dataset('noindex pages', [
    'search' => [['search'], ''],
    'search with a query' => [['search', ['q' => 'boots']], ''],
    'search with a filter' => [['search'], '?industry[]=Construction'],
    'request a quote' => [['quote'], ''],
    'request a quote for a product' => [['quote'], '?product=1'],
    'compare' => [['compare'], ''],
    'login' => [['login'], ''],
    'register' => [['register'], ''],
    'forgot password' => [['password.request'], ''],
]);

it('says index, follow on every indexable page in production', function (array $route, string $query): void {
    SeoEnvironment::production();

    $response = $this->get(route(...$route).$query)->assertOk();

    $response->assertSee(SeoEnvironment::INDEX, false)->assertDontSee('noindex', false);
    expect($response->headers->get('X-Robots-Tag'))->toBeNull();
})->with('indexable pages');

it('says noindex, follow on the pages with nothing to index in production', function (array $route, string $query): void {
    SeoEnvironment::production();

    $this->get(route(...$route).$query)->assertOk()->assertSee(SeoEnvironment::NOINDEX_FOLLOW, false);
})->with('noindex pages');

it('says noindex, follow on the cart, the account and favourites for a signed-in customer in production', function (string $name): void {
    SeoEnvironment::production();
    $this->actingAs(User::factory()->create(), 'web');

    $this->get(route($name))->assertOk()->assertSee(SeoEnvironment::NOINDEX_FOLLOW, false);
})->with(['cart', 'account', 'account.orders', 'account.invoices', 'account.addresses', 'favourites']);

it('says noindex, follow on a 404 page in production, even on a route that exists', function (string $url): void {
    SeoEnvironment::production();

    $this->get($url)->assertNotFound()->assertSee(SeoEnvironment::NOINDEX_FOLLOW, false);
})->with(['/no-such-page', '/shop/no-such-category', '/products/no-such-product', '/brands/no-such-brand', '/ppe-health-check']);

it('says noindex, nofollow, with an X-Robots-Tag header, on every page outside production', function (string $environment, array $route, string $query): void {
    app()->detectEnvironment(fn (): string => $environment);

    $this->get(route(...$route).$query)
        ->assertOk()
        ->assertSee(SeoEnvironment::NOINDEX_NOFOLLOW, false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
})->with(['testing', 'local', 'staging'])->with([
    'home' => [['home'], ''],
    'product' => [['product', 'safety-jogger-ligero'], ''],
    'category page 2' => [['category', 'safety-footwear'], '?page=2'],
    'search' => [['search'], ''],
    'login' => [['login'], ''],
]);

it('puts the X-Robots-Tag header on non-HTML responses outside production, and not in production', function (): void {
    $this->get('/robots.txt')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    SeoEnvironment::production();

    expect($this->get('/robots.txt')->headers->get('X-Robots-Tag'))->toBeNull();
});

it('decides from the environment alone: no application setting can turn the guard off', function (): void {
    // Whatever the old flag or the debug switch says, a non-production environment is closed and production is open.
    config()->set('store.noindex', false);
    config()->set('app.debug', false);

    expect(app(SeoRobots::class)->directive('home'))->toBe(SeoRobots::NOINDEX_NOFOLLOW);

    SeoEnvironment::production();
    config()->set('store.noindex', true);
    config()->set('app.debug', true);

    expect(app(SeoRobots::class)->directive('home'))->toBe(SeoRobots::INDEX);
});

it('marks every route group of the rules table', function (string $name, bool $indexable): void {
    expect(app(SeoRobots::class)->routeIsIndexable($name))->toBe($indexable);
})->with([
    ['home', true], ['about', true], ['shop', true], ['category', true], ['brands', true], ['brands.show', true], ['product', true],
    ['terms', true], ['delivery', true], ['returns', true], ['size-guide', true], ['wear-trials', true],
    ['search', false], ['quote', false], ['compare', false], ['compare.toggle', false], ['login', false], ['register', false],
    ['account', false], ['account.orders.show', false], ['account.addresses.create', false],
    ['cart', false], ['checkout', false], ['checkout.complete', false], ['favourites', false], ['unsubscribe', false],
]);

it('treats a request with no route name as not indexable', function (): void {
    expect(app(SeoRobots::class)->routeIsIndexable(null))->toBeFalse();
});

it('keeps robots logic out of every view and component', function (): void {
    $found = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $file) {
        if ($file->isFile() && str_contains((string) file_get_contents($file->getPathname()), 'name="robots"')) {
            $found[] = str_replace(resource_path('views').DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }

    // Only the two page layouts print the tag, and only from what App\Domain\Seo gave them.
    sort($found);

    expect($found)->toBe([
        'components'.DIRECTORY_SEPARATOR.'layouts'.DIRECTORY_SEPARATOR.'checkout.blade.php',
        'components'.DIRECTORY_SEPARATOR.'layouts'.DIRECTORY_SEPARATOR.'storefront.blade.php',
    ]);
});
