<?php

declare(strict_types=1);

function shopByIndustry(string $html): string
{
    preg_match('#<section[^>]*data-shop-by-industry.*?</section>#s', $html, $section);

    return $section[0] ?? '';
}

it('shows one tile for each industry in config, in a labelled region', function (): void {
    $section = shopByIndustry($this->get(route('home'))->assertOk()->getContent());
    $tiles = config('homepage.industries');

    expect($section)->toContain('aria-label="Industries we supply"')
        ->and($tiles)->toHaveCount(12)
        ->and(substr_count($section, 'data-industry-tile'))->toBe(12);

    foreach ($tiles as $tile) {
        expect($section)->toContain('>'.htmlspecialchars($tile['label'], ENT_QUOTES).'</span>');
    }
});

it('lists the industries alphabetically', function (): void {
    $labels = array_column(config('homepage.industries'), 'label');
    $sorted = $labels;
    sort($sorted, SORT_NATURAL | SORT_FLAG_CASE);

    expect($labels)->toBe($sorted);
});

it('links each tile to the search filtered by its industry, and the merged tile to both of its industries', function (): void {
    $section = shopByIndustry($this->get(route('home'))->assertOk()->getContent());

    preg_match_all('#<a[^>]*href="([^"]*)"[^>]*data-industry-link[^>]*>#', $section, $links);

    expect($links[1])->toHaveCount(12);

    foreach (config('homepage.industries') as $index => $tile) {
        expect(html_entity_decode($links[1][$index]))->toBe(route('search', ['industry' => $tile['industries']]));
    }

    $food = collect(config('homepage.industries'))->firstWhere('slug', 'food-hospitality');

    expect($food['industries'])->toBe(['Food & beverages', 'Catering']);
});

it('has a picture file at both sizes for every tile', function (): void {
    foreach (config('homepage.industries') as $tile) {
        expect(public_path("images/industries/{$tile['slug']}-432.webp"))->toBeFile()
            ->and(public_path("images/industries/{$tile['slug']}-864.webp"))->toBeFile();
    }
});

it('keeps each picture lazy, sized and decorative, with the label as the link name', function (): void {
    $section = shopByIndustry($this->get(route('home'))->assertOk()->getContent());

    preg_match_all('#<img[^>]*>#', $section, $images);

    expect($images[0])->toHaveCount(12);

    foreach ($images[0] as $image) {
        expect($image)->toContain('alt=""')
            ->toContain('loading="lazy"')
            ->toContain('width="864"')
            ->toContain('height="864"')
            ->toContain('srcset=');
    }
});

it('leaves the section out when there are no tiles', function (): void {
    config(['homepage.industries' => []]);

    expect(shopByIndustry($this->get(route('home'))->assertOk()->getContent()))->toBe('');
});

it('lays the twelve tiles out as two rows of six on a wide screen', function (): void {
    $css = (string) file_get_contents(resource_path('css/shop-by-industry.css'));

    expect(count(config('homepage.industries')))->toBe(12)
        ->and($css)->toMatch('/min-width: 1200px\) \{ \.sbi \{ --sbi-cols: 6;/')
        ->and($css)->toContain('nth-child(6n+6)');
});

it('zooms the photo and slides the label by transform and opacity only, hover for a real pointer only, and animates whatever the reduced motion setting says', function (): void {
    $css = (string) file_get_contents(resource_path('css/shop-by-industry.css'));

    expect($css)->toContain('@media (hover: hover) and (pointer: fine)')
        ->and($css)->not->toContain('transition-duration: 0s')
        ->and($css)->toMatch('/--sbi-speed:\s*\.[5-9]\d*s/')
        ->and($css)->not->toMatch('/transition:[^;]*\b(height|top|margin)\b/')
        ->and(file_get_contents(resource_path('css/app.css')))->toContain("@import './shop-by-industry.css';");
});
