<?php

declare(strict_types=1);

use App\Domain\Catalogue\Keys\CatalogueKeys;
use App\Domain\Seo\ListingMeta;
use Tests\Support\SearchIndex;

// The keyword-led title and meta description of a category or brand page (config/seo.php, listing_meta), and the
// plain heading kept by every filtered, searched or paged listing.

beforeEach(function (): void {
    SearchIndex::use();
});

/** @return array{title: string, description: string} */
function headMeta(string $html): array
{
    preg_match('#<title>(.*?)</title>#s', $html, $title);
    preg_match('#<meta name="description" content="([^"]*)"#', $html, $description);

    return ['title' => html_entity_decode($title[1] ?? ''), 'description' => html_entity_decode($description[1] ?? '')];
}

it('gives a category its keyword-led title and description', function (): void {
    $meta = headMeta($this->get(route('category', 'safety-footwear/safety-boots'))->assertOk()->getContent());

    expect($meta['title'])->toBe('Safety Boots UK: Steel Toe Cap Work Boots | Frontline Safety Gear')
        ->and($meta['description'])->toStartWith('Shop safety boots in the UK')->toContain('Trade pricing')
        ->and(mb_strlen($meta['description']))->toBeLessThanOrEqual(160);
});

it('keeps the plain heading on a category with no entry in the config', function (): void {
    config()->set('seo.listing_meta', []);

    $meta = headMeta($this->get(route('category', 'safety-footwear/safety-boots'))->assertOk()->getContent());

    expect($meta['title'])->toBe('Safety Boots | Frontline Safety Gear')
        ->and($meta['description'])->toStartWith('Shop Safety Boots at Frontline Safety Gear');
});

it('keeps the plain heading on a paged or filtered listing', function (): void {
    config()->set('store.listing_per_page', 1);

    $paged = headMeta($this->get(route('category', 'safety-footwear').'?page=2')->assertOk()->getContent());
    $filtered = headMeta($this->get(route('category', 'safety-footwear/safety-boots').'?colour[]=black')->assertOk()->getContent());

    expect($paged['title'])->toBe('Safety Footwear - Page 2 | Frontline Safety Gear')
        ->and($filtered['title'])->not->toStartWith('Safety Boots UK');
});

it('gives a single brand page a title and description naming the brand', function (): void {
    $meta = headMeta($this->get(route('brands.show', 'safety-jogger'))->assertOk()->getContent());

    expect($meta['title'])->toBe('Safety Jogger PPE & Workwear Supplier UK | Frontline Safety Gear')
        ->and($meta['description'])->toStartWith('Shop the Safety Jogger range')->toContain('UK trade supplier');
});

it('has a config entry only for categories that exist, each with a title and a sentence', function (): void {
    foreach (config('seo.listing_meta') as $handle => $entry) {
        expect($entry)->toHaveCount(2)
            ->and(CatalogueKeys::collection($handle)->id)->toBeInt()
            ->and(mb_strlen($entry[0]))->toBeLessThanOrEqual(60)
            ->and(mb_strlen($entry[1].' Trade pricing, bulk orders and fast nationwide dispatch for UK businesses.'))->toBeLessThanOrEqual(260);
    }

    expect(app(ListingMeta::class)->forBrand('Beeswift')['title'])->toBe('Beeswift PPE & Workwear Supplier UK');
});

it('describes the main product picture with the brand, name, safety class and colour', function (): void {
    $html = $this->get(route('product', 'safety-jogger-ligero').'?colour=black')->assertOk()->getContent();

    preg_match('#<img[^>]*data-gallery-main[^>]*>#s', $html, $image);
    preg_match('#alt="([^"]*)"#', $image[0] ?? '', $alt);

    expect($alt[1] ?? '')->toBe('Safety Jogger LIGERO S1P in Black');
});
