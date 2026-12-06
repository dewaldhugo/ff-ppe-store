<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Tests\Support\SearchIndex;

// The Tiger Grip landing page (/tiger-grip): the brand's copy and banner, a grid of every product of the brand, the Vimeo video under the products.

beforeEach(function (): void {
    config()->set('store.noindex', true);
    SearchIndex::use();
});

it('shows the banner, the copy, the results table, the video and the brand references', function (): void {
    $html = $this->get(route('tiger-grip'))->assertOk()->getContent();

    expect($html)->toContain('Tiger Grip anti-slip overshoes')
        ->toContain('data-tiger-grip-banner')
        ->toContain('40% of work accidents')
        ->toContain('data-tiger-grip-results')
        ->toContain('data-tiger-grip-references')
        ->and(substr_count($html, '<h1'))->toBe(1);
});

it('shows the banner full width, then the text on the left and the Vimeo video on the right, above the products', function (): void {
    $html = $this->get(route('tiger-grip'))->getContent();

    preg_match('#<img[^>]*data-tiger-grip-banner[^>]*>#', $html, $banner);

    expect($banner[0])->toContain('w-full')
        ->and($html)->toContain('https://player.vimeo.com/video/390927229?h=e23792852e')
        ->and(strpos($html, 'data-tiger-grip-banner'))->toBeLessThan(strpos($html, 'data-tiger-grip-text'))
        ->and(strpos($html, 'data-tiger-grip-text'))->toBeLessThan(strpos($html, 'data-tiger-grip-video'))
        ->and(strpos($html, 'data-tiger-grip-video'))->toBeLessThan(strpos($html, 'data-tiger-grip-products'));

    preg_match('#<div[^>]*data-tiger-grip-intro[^>]*>#', $html, $intro);

    expect($intro[0])->toContain('lg:grid-cols-2');
});

it('lists the published products of the brand it is given, and no others', function (): void {
    $html = Blade::render('<x-storefront.brand-range brand="Amblers Safety" />');

    expect($html)->toContain('data-brand-range')
        ->toContain('FS9')
        ->not->toContain('Classic');
});

it('draws nothing for a brand with no products', function (): void {
    expect(trim(Blade::render('<x-storefront.brand-range brand="No Such Brand" />')))->toBe('');
});

it('is linked in the main menu straight after Products, and in the footer', function (): void {
    $html = $this->get(route('about'))->assertOk()->getContent();

    preg_match('#<nav aria-label="Main".*?</nav>#s', $html, $nav);

    expect(strpos($nav[0], 'data-products-button'))->toBeLessThan(strpos($nav[0], '>Tiger Grip<'))
        ->and(strpos($nav[0], '>Tiger Grip<'))->toBeLessThan(strpos($nav[0], '>Brands<'))
        ->and($nav[0])->toContain('href="'.route('tiger-grip').'"');

    preg_match('#<footer.*?</footer>#s', $html, $footer);

    expect($footer[0])->toContain('href="'.route('tiger-grip').'"');
});
