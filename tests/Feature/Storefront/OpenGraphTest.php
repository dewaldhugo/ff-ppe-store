<?php

declare(strict_types=1);

use App\Models\User;
use Tests\Support\SearchIndex;

beforeEach(function (): void {
    config()->set('store.noindex', false);
});

it('gives every indexable page Open Graph and Twitter Card tags, falling back to the store logo', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    expect($html)->toContain('<meta property="og:site_name" content="Frontline Safety Gear">')
        ->toContain('<meta property="og:type" content="website">')
        ->toContain('<meta property="og:title" content="Frontline Safety Gear">')
        ->toContain('<meta property="og:url" content="'.e(url('/')).'">')
        ->toContain('<meta property="og:image" content="'.e(asset('images/frontline-logo.png')).'">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->toContain('<meta name="twitter:image" content="'.e(asset('images/frontline-logo.png')).'">');
});

it('leaves Open Graph tags off a noindex page, such as the sign-in page', function (): void {
    $html = $this->get(route('login'))->assertOk()->getContent();

    expect($html)->not->toContain('og:site_name')->not->toContain('twitter:card');
});

it('gives a product page its own image and og:type of product', function (): void {
    SearchIndex::use();
    $this->actingAs(User::factory()->create(), 'web');

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();

    preg_match('#<meta property="og:image" content="([^"]+)">#', $html, $match);

    expect($html)->toContain('<meta property="og:type" content="product">')
        ->and($match[1] ?? '')->not->toBeEmpty()
        ->and($match[1] ?? '')->not->toBe(asset('images/frontline-logo.png'));
});
