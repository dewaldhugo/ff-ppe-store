<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Store;
use Lunar\Models\Url;
use Tests\Support\SearchIndex;
use Tests\Support\SeoEnvironment;

beforeEach(function (): void {
    SearchIndex::use();
    $this->actingAs(User::factory()->create(), 'web');
});

/**
 * Every <script type="application/ld+json"> block on the page, decoded.
 *
 * @return list<array<string, mixed>>
 */
function ldJsonBlocks(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

    return array_map(fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
}

it('puts Organization and WebSite (with a search action) on the home page only', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();
    // The intro video beside the home text adds its own VideoObject block.
    $blocks = array_values(array_filter(ldJsonBlocks($html), fn (array $block): bool => ($block['@type'] ?? null) !== 'VideoObject'));

    expect($blocks)->toHaveCount(1);

    $graph = $blocks[0]['@graph'];
    $types = array_column($graph, '@type');

    expect($types)->toContain('Organization')->toContain('WebSite');

    $organization = $graph[array_search('Organization', $types, true)];
    $website = $graph[array_search('WebSite', $types, true)];

    expect($organization['name'])->toBe(Store::name())
        ->and($organization['url'])->toBe(url('/'))
        ->and($website['potentialAction']['target']['urlTemplate'])->toBe(route('search').'?q={search_term_string}');

    // Not shown on any other page.
    expect($this->get(route('shop'))->getContent())->not->toContain('"@type":"Organization"');
});

it('puts BreadcrumbList and Product markup on the product page, starting from Home', function (): void {
    $product = Url::query()->where('slug', 'safety-jogger-ligero')->sole()->element;

    $html = $this->get(route('product', 'safety-jogger-ligero'))->assertOk()->getContent();
    $blocks = ldJsonBlocks($html);
    $types = array_column($blocks, '@type');

    expect($types)->toContain('Product')->toContain('BreadcrumbList');

    $breadcrumbs = $blocks[array_search('BreadcrumbList', $types, true)];

    expect($breadcrumbs['itemListElement'][0])->toMatchArray(['position' => 1, 'name' => 'Home', 'item' => route('home')]);

    $last = end($breadcrumbs['itemListElement']);
    expect($last['item'])->toBe(route('product', 'safety-jogger-ligero'))
        ->and($last['name'])->toContain((string) $product->translateAttribute('name'));
});

it('puts BreadcrumbList and ItemList on an unfiltered category listing, both starting from the canonical page', function (): void {
    $html = $this->get(route('category', 'safety-footwear'))->assertOk()->getContent();
    $blocks = ldJsonBlocks($html);
    $types = array_column($blocks, '@type');

    expect($types)->toContain('BreadcrumbList')->toContain('ItemList');

    $itemList = $blocks[array_search('ItemList', $types, true)];

    expect($itemList['url'])->toBe(route('category', 'safety-footwear'))
        ->and($itemList['itemListElement'])->not->toBeEmpty();

    foreach ($itemList['itemListElement'] as $item) {
        expect($item)->toHaveKeys(['position', 'url', 'name']);
    }
});

it('leaves ItemList off a filtered or paged listing, since that is not the canonical page', function (): void {
    // The fixture catalogue is too small for a second page of 40: one product a page gives it several.
    config()->set('store.listing_per_page', 1);

    $filtered = ldJsonBlocks($this->get(route('category', 'safety-footwear').'?in_stock=1')->getContent());
    $paged = ldJsonBlocks($this->get(route('category', 'safety-footwear').'?page=2')->getContent());

    expect(array_column($filtered, '@type'))->not->toContain('ItemList')
        ->and(array_column($paged, '@type'))->not->toContain('ItemList');
});

it('keeps every listing indexable in production except search, whose canonical stays on the listing', function (): void {
    // The fixture catalogue is too small for a second page of 40: one product a page gives it several.
    config()->set('store.listing_per_page', 1);

    SeoEnvironment::production();

    foreach (['', '?in_stock=1', '?page=2'] as $query) {
        $this->get(route('category', 'safety-footwear').$query)->assertSee(SeoEnvironment::INDEX, false);
    }

    $this->get(route('search'))->assertSee(SeoEnvironment::NOINDEX_FOLLOW, false);
    $this->get(route('search', ['q' => 'boots']))->assertSee(SeoEnvironment::NOINDEX_FOLLOW, false);
});
