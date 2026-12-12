<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Store;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config()->set('store.name', 'Frontline Safety Gear');
    config()->set('store.phone', 'TBC');
    config()->set('store.email', 'TBC');
});

it('renders a page with the skip link, header, search, main and footer', function (): void {
    $this->get(route('shop'))
        ->assertOk()
        ->assertSee('Skip to main content')
        ->assertSee('<form action="'.route('search').'" method="get" role="search"', false)
        ->assertSee('Search products')
        ->assertSee('<main id="main"', false)
        ->assertSee('<footer', false)
        ->assertSee('lang="en-GB"', false);
});

it('has no VAT toggle, route or session state left, and says that prices are ex VAT', function (): void {
    $html = $this->get(route('shop'))->assertOk()->getContent();

    expect($html)->not->toContain('data-vat-toggle')
        ->and($html)->not->toContain('aria-pressed')
        ->and($html)->not->toContain('inc VAT')
        ->and(Route::has('vat-mode'))->toBeFalse()
        ->and(enum_exists('App\\Domain\\Pricing\\VatDisplayMode'))->toBeFalse();

    $this->post('/vat-mode', ['mode' => 'inc'])->assertNotFound();

    expect(session()->has('vat_display_mode'))->toBeFalse();
});

it('shows the logo in the header, linked to the home page, with the store name as its alt text', function (): void {
    $html = $this->get(route('shop'))->assertOk()->getContent();

    preg_match('#<a href="'.preg_quote(route('home'), '#').'"[^>]*data-site-logo[^>]*>.*?</a>#s', $html, $link);

    expect($link)->not->toBeEmpty()
        ->and($link[0])->toContain('src="'.asset('images/frontline-logo.png').'"')
        ->and($link[0])->toContain('alt="Frontline Safety Gear"')
        ->and(is_file(public_path('images/frontline-logo.png')))->toBeTrue()
        ->and(is_file(public_path('images/frontline-logo-white.png')))->toBeTrue()
        ->and(is_file(public_path('images/the-bridge-group-logo.svg')))->toBeFalse()
        ->and(is_file(public_path('images/the-bridge-group-logo-white.svg')))->toBeFalse();
});

it('has the favicon and touch icon on the storefront and the checkout, and the files exist', function (): void {
    $storefront = $this->get(route('shop'))->assertOk()->getContent();

    foreach (['favicon.ico', 'favicon.png', 'apple-touch-icon.png'] as $file) {
        expect($storefront)->toContain(asset($file))
            ->and(filesize(public_path($file)))->toBeGreaterThan(0);
    }

    expect($storefront)->toContain('rel="apple-touch-icon"')
        // The checkout has its own <head>, so it includes the same component.
        ->and(file_get_contents(resource_path('views/components/layouts/checkout.blade.php')))->toContain('<x-storefront.favicons />');
});

it('uses the Frontline logos and favicon in the admin panel', function (): void {
    $panel = Filament::getPanel('lunar');

    expect($panel->getBrandLogo())->toBe(asset('images/frontline-logo.png'))
        ->and($panel->getDarkModeBrandLogo())->toBe(asset('images/frontline-logo-white.png'))
        ->and($panel->getFavicon())->toBe(asset('favicon.png'));
});

it('has a top bar with the contact details on the left and the Log in and Register buttons on the right', function (): void {
    $html = $this->get(route('shop'))->getContent();

    preg_match('#<div class="surface-dark bg-brand-charcoal.*?</ul>\s*<ul.*?</ul>#s', $html, $bar);

    expect($bar[0])->not->toContain('Trade supplier')
        // Contact first (left), account buttons after it (right).
        ->and(strpos($bar[0], 'data-top-bar-contact'))->toBeLessThan(strpos($bar[0], 'data-top-bar-account'))
        ->and(strpos($bar[0], 'data-store-phone'))->toBeLessThan(strpos($bar[0], 'data-top-bar-account'))
        ->and(strpos($bar[0], 'data-store-email'))->toBeLessThan(strpos($bar[0], 'data-top-bar-account'))
        // Log in and Register look like buttons: a border, padding and rounded corners.
        ->and($bar[0])->toMatch('#<a href="'.preg_quote(route('login'), '#').'" class="[^"]*rounded-md[^"]*border[^"]*px-3[^"]*"[^>]*data-login-link#')
        ->and($bar[0])->toMatch('#<a href="'.preg_quote(route('register'), '#').'" class="[^"]*rounded-md[^"]*bg-brand-teal[^"]*"[^>]*data-register-link#')
        ->and($bar[0])->toContain('href="'.route('login').'"')
        ->and($bar[0])->toContain('href="'.route('register').'"')
        ->and($bar[0])->not->toContain('href="'.route('account').'"')
        // Placeholders are plain text, never a dead tel: or mailto: link.
        ->and($bar[0])->toContain('data-store-phone>TBC<')
        ->and($bar[0])->toContain('data-store-email>TBC<')
        ->and($bar[0])->not->toContain('tel:')
        ->and($bar[0])->not->toContain('mailto:');
});

it('links the phone and email once they are real', function (): void {
    config()->set('store.phone', '020 7946 0000');
    config()->set('store.email', 'trade@example.test');

    $html = $this->get(route('shop'))->getContent();

    expect($html)->toContain('href="tel:02079460000"')
        ->and($html)->toContain('href="mailto:trade@example.test"')
        ->and(Store::phoneHref())->toBe('tel:02079460000');
});

it('shows a phone icon and an email icon in the top bar, hidden from screen readers', function (): void {
    config()->set('store.phone', '+44 7557 687679');
    config()->set('store.email', 'info@frontlinesafetygear.com');

    $html = $this->get(route('shop'))->getContent();

    preg_match('#<ul[^>]*data-top-bar-contact.*?</ul>#s', $html, $contact);

    expect($contact[0])->toMatch('#<svg aria-hidden="true"[^>]*data-top-bar-icon="phone"#')
        ->and($contact[0])->toMatch('#<svg aria-hidden="true"[^>]*data-top-bar-icon="email"#')
        // The icon comes before its text, and the number and address are still real links.
        ->and(strpos($contact[0], 'data-top-bar-icon="phone"'))->toBeLessThan(strpos($contact[0], 'href="tel:'))
        ->and(strpos($contact[0], 'data-top-bar-icon="email"'))->toBeLessThan(strpos($contact[0], 'href="mailto:'))
        ->and($contact[0])->toContain('href="tel:+447557687679"')
        ->and($contact[0])->toContain('>+44 7557 687679</a>')
        ->and($html)->toContain('<div class="surface-dark bg-brand-charcoal');
});

it('shows the UK and EU flags with a subtle white border and "Delivery: UK, EU" after the contact details when EU delivery is on', function (): void {
    config(['store.eu_delivery' => true]);

    $html = $this->get(route('shop'))->assertOk()->getContent();

    preg_match('#<ul[^>]*data-top-bar-contact.*?</ul>#s', $html, $contact);
    preg_match('#<li[^>]*data-top-bar-flags.*?</li>#s', $contact[0] ?? '', $flags);
    preg_match_all('#<img[^>]*data-flag[^>]*>#', $flags[0] ?? '', $images);

    expect($flags[0] ?? '')->toContain('src="'.asset('images/flags/gb.svg').'"')->toContain('alt="United Kingdom"')
        ->toContain('src="'.asset('images/flags/eu.svg').'"')->toContain('alt="European Union"')
        // The label is on the right of the flags.
        ->and(strpos($flags[0], 'data-flag="eu"'))->toBeLessThan(strpos($flags[0], 'data-top-bar-delivery'))
        ->and($flags[0])->toMatch('#data-top-bar-delivery>Delivery: UK, EU</span>#')
        ->and(strpos($contact[0], 'data-top-bar-icon="email"'))->toBeLessThan(strpos($contact[0], 'data-top-bar-flags'))
        ->and($images[0])->toHaveCount(2)
        ->and(public_path('images/flags/gb.svg'))->toBeFile()
        ->and(public_path('images/flags/eu.svg'))->toBeFile();

    foreach ($images[0] as $image) {
        expect($image)->toContain('border border-white/30')->toContain('w-[33px]')->toContain('rounded-[3px]');
    }

    // The same sizes as the product page label: 33px wide, the UK 22px tall and the EU 23px.
    expect($images[0][0])->toContain('height="22"')->toContain('h-[22px]')
        ->and($images[0][1])->toContain('height="23"')->toContain('h-[23px]');
});

it('shows only the UK flag and "Delivery: UK" in the top bar while EU delivery is off', function (): void {
    config(['store.eu_delivery' => false]);

    $html = $this->get(route('shop'))->assertOk()->getContent();

    preg_match('#<li[^>]*data-top-bar-flags.*?</li>#s', $html, $flags);

    expect($flags[0] ?? '')->toContain('data-flag="uk"')->not->toContain('data-flag="eu"')
        ->toMatch('#data-top-bar-delivery>Delivery: UK</span>#');
});

it('has no cart link for a guest', function (): void {
    $html = $this->get(route('shop'))->assertOk()->getContent();

    expect($html)->not->toContain('data-cart-link')
        ->and($html)->not->toContain('data-cart-count')
        ->and($html)->not->toContain('href="'.route('cart').'"');
});

it('has a cart link with an item count badge of zero for a signed-in customer', function (): void {
    $this->actingAs(User::factory()->create(), 'web');

    $html = $this->get(route('shop'))->getContent();

    preg_match('#<a\s+href="'.preg_quote(route('cart'), '#').'"[^>]*data-cart-link.*?</a>#s', $html, $cart);

    expect($cart)->not->toBeEmpty()
        ->and($cart[0])->toContain('aria-label="Cart, 0 items"')
        ->and($cart[0])->toMatch('#data-cart-count[^>]*>0<#');
});

it('has Log in and Register in the top bar, in place of Account', function (): void {
    $html = $this->get(route('shop'))->getContent();

    preg_match('#<div class="surface-dark bg-brand-charcoal.*?</ul>\s*<ul.*?</ul>#s', $html, $bar);

    expect($bar[0])->toMatch('#<a href="'.preg_quote(route('login'), '#').'"[^>]*data-login-link>Log in</a>#')
        ->and($bar[0])->toMatch('#<a href="'.preg_quote(route('register'), '#').'"[^>]*data-register-link>Register</a>#')
        ->and($bar[0])->not->toContain('>Account<')
        ->and(route('login', absolute: false))->toBe('/login')
        ->and(route('register', absolute: false))->toBe('/register');
});

it('has the main navigation: Home, Products, About and Contact', function (): void {
    $html = $this->get(route('about'))->getContent();

    preg_match('#<nav aria-label="Main".*?</nav>#s', $html, $nav);

    expect($nav[0])->toContain('href="'.route('home').'"')
        ->and($nav[0])->toMatch('#href="'.preg_quote(route('about'), '#').'"[^>]*aria-current="page"#')
        ->and($nav[0])->toContain('href="'.route('contact').'"')
        ->and($nav[0])->toContain('data-products-button')
        // The no-JavaScript fallback for the Products button.
        ->and($nav[0])->toContain('href="'.route('shop').'"');
});

it('lets a visitor without JavaScript reach the menus as plain links', function (): void {
    $html = $this->get(route('shop'))->getContent();

    // The plain Products link is hidden when JavaScript runs. A display utility
    // beside `hidden` would show it next to the Products button.
    preg_match('#<a[^>]*data-products-link[^>]*>#', $html, $fallback);

    expect($fallback[0])->toContain('class="hidden no-js:inline-flex ')
        ->and($fallback[0])->not->toMatch('#\s(?:inline-block|inline-flex|block|flex)\s#')
        ->and($html)->toContain('<html lang="en-GB" class="no-js">')
        ->and($html)->toContain("document.documentElement.classList.remove('no-js')")
        ->and($html)->toContain('no-js:hidden');
});

it('loads Livewire\'s Alpine once on every page, for the menus', function (): void {
    foreach ([route('home'), route('shop'), route('about')] as $uri) {
        expect(substr_count($this->get($uri)->getContent(), '/livewire/livewire.js'))->toBe(1, $uri);
    }
});
