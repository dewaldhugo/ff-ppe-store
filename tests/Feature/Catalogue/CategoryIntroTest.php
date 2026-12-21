<?php

declare(strict_types=1);

use App\Domain\Catalogue\Keys\CatalogueKeys;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Attribute;
use Lunar\Models\Collection;
use Tests\Support\SearchIndex;

// The intro text under a category's heading: the collection's Description, seeded from config/category_intros.php
// by catalogue:seed-category-intros and edited by staff in the admin. First, unfiltered page only.

beforeEach(function (): void {
    SearchIndex::use();
});

function setIntro(string $handle, string $html): void
{
    $collection = CatalogueKeys::collection($handle);
    $collection->update(['attribute_data' => $collection->attribute_data->merge([
        'description' => new TranslatedText(['en' => new Text($html)]),
    ])]);
}

function introOf(string $html): string
{
    preg_match('#<div[^>]*data-category-intro[^>]*>(.*?)</div>#s', $html, $match);

    return trim(preg_replace('/\s+/', ' ', strip_tags($match[1] ?? '')) ?? '');
}

it('shows the intro under the heading of the first, unfiltered page of a category', function (): void {
    setIntro('safety-boots', '<p>First paragraph about boots.</p><p>Second paragraph.</p>');

    $html = $this->get(route('category', 'safety-footwear/safety-boots'))->assertOk()->getContent();

    expect(introOf($html))->toBe('First paragraph about boots. Second paragraph.')
        ->and(strpos($html, 'data-category-intro'))->toBeGreaterThan(strpos($html, '<h1'))
        ->and(strpos($html, 'data-category-intro'))->toBeLessThan(strpos($html, 'results-heading'));
});

it('does not show it on a later page, a filtered listing, a category with no text, a brand page or search', function (): void {
    config()->set('store.listing_per_page', 1);
    setIntro('safety-boots', '<p>Boots intro.</p>');

    expect($this->get(route('category', 'safety-footwear/safety-boots').'?page=2')->getContent())->not->toContain('data-category-intro')
        ->and($this->get(route('category', 'safety-footwear/safety-boots').'?colour[]=black')->getContent())->not->toContain('data-category-intro')
        ->and($this->get(route('category', 'safety-footwear/safety-shoes'))->getContent())->not->toContain('data-category-intro')
        ->and($this->get(route('brands.show', 'safety-jogger'))->getContent())->not->toContain('data-category-intro')
        ->and($this->get(route('search'))->getContent())->not->toContain('data-category-intro');
});

it('shows staff text as plain, escaped paragraphs, never as markup', function (): void {
    setIntro('safety-boots', '<p>Safe &amp; sound</p><script>alert(1)</script><p><a href="javascript:alert(2)">link</a></p>');

    $html = $this->get(route('category', 'safety-footwear/safety-boots'))->assertOk()->getContent();

    preg_match('#<div[^>]*data-category-intro[^>]*>.*?</div>#s', $html, $block);

    expect($block[0] ?? '')->toContain('Safe &amp; sound')->not->toContain('<script')->not->toContain('javascript:')->not->toContain('<a ');
});

it('seeds the draft intro into empty categories, makes the field rich text, and shows it', function (): void {
    $this->artisan('catalogue:seed-category-intros')->assertSuccessful();

    $html = $this->get(route('category', 'safety-footwear/safety-boots'))->assertOk()->getContent();
    $field = Attribute::query()->where('attribute_type', Collection::morphName())->where('handle', 'description')->firstOrFail();

    expect(introOf($html))->toStartWith('Safety boots for work in the UK')
        ->and($field->configuration->get('richtext'))->toBeTrue();
});

it('never overwrites text staff have written, unless forced, and writes nothing on a dry run', function (): void {
    setIntro('safety-boots', '<p>Written by staff.</p>');

    $this->artisan('catalogue:seed-category-intros', ['--dry-run' => true])->assertSuccessful();

    expect(introOf($this->get(route('category', 'safety-footwear/safety-boots'))->getContent()))->toBe('Written by staff.')
        ->and($this->get(route('category', 'safety-footwear/safety-shoes'))->getContent())->not->toContain('data-category-intro');

    $this->artisan('catalogue:seed-category-intros')->assertSuccessful();

    expect(introOf($this->get(route('category', 'safety-footwear/safety-boots'))->getContent()))->toBe('Written by staff.')
        ->and(introOf($this->get(route('category', 'safety-footwear/safety-shoes'))->getContent()))->toStartWith('Safety shoes for work');

    $this->artisan('catalogue:seed-category-intros', ['--force' => true])->assertSuccessful();

    expect(introOf($this->get(route('category', 'safety-footwear/safety-boots'))->getContent()))->toStartWith('Safety boots for work');
});

it('has a draft only for categories that exist, in UK English with no em dashes', function (): void {
    foreach (config('category_intros') as $handle => $text) {
        expect(CatalogueKeys::collection($handle)->id)->toBeInt()
            ->and($text)->not->toContain('—')->not->toContain('–')->not->toContain('<')
            ->and(str_word_count($text))->toBeLessThan(120);
    }

    expect(array_keys(config('category_intros')))->toEqual(array_keys(config('seo.listing_meta')));
});

function metaDescriptionOf(string $html): string
{
    preg_match('#<meta name="description" content="([^"]*)"#', $html, $match);

    return html_entity_decode($match[1] ?? '');
}

it('uses whole sentences from the intro as the meta description of the unfiltered first page', function (): void {
    setIntro('safety-boots', '<p>Safety boots for work in the UK. Steel toe cap and metal free styles from trusted brands, with the safety class on each product so you can match the boot to the risks on your site.</p><p>Second paragraph.</p>');

    $html = $this->get(route('category', 'safety-footwear/safety-boots'))->assertOk()->getContent();

    expect(metaDescriptionOf($html))->toBe('Safety boots for work in the UK.');

    setIntro('safety-boots', '<p>Safety boots for work in the UK. Steel toe cap and metal free styles.</p><p>Choose by class.</p>');

    expect(metaDescriptionOf($this->get(route('category', 'safety-footwear/safety-boots'))->getContent()))
        ->toBe('Safety boots for work in the UK. Steel toe cap and metal free styles. Choose by class.');
});

it('keeps the configured description when a category has no intro, and on filtered or later pages', function (): void {
    $plain = metaDescriptionOf($this->get(route('category', 'safety-footwear/safety-boots'))->getContent());

    expect($plain)->not->toBe('')->and($plain)->not->toContain('Written by staff');

    setIntro('safety-boots', '<p>Written by staff.</p>');

    expect(metaDescriptionOf($this->get(route('category', 'safety-footwear/safety-boots'))->getContent()))->toBe('Written by staff.')
        ->and(metaDescriptionOf($this->get(route('category', ['path' => 'safety-footwear/safety-boots', 'in_stock' => 1]))->getContent()))->not->toContain('Written by staff');
});
