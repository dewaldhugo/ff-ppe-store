<?php

declare(strict_types=1);

use App\Models\StorefrontBrand;
use Database\Seeders\StorefrontBrandSeeder;
use Lunar\Models\Brand;
use Tests\Support\SearchIndex;

beforeEach(function (): void {
    SearchIndex::use();
});

/**
 * Product names in a listing grid.
 *
 * @return list<string>
 */
function brandGridNames(string $html): array
{
    preg_match('#<ul[^>]*data-testid="product-grid".*?</ul>#s', $html, $grid);
    preg_match_all('#<h3[^>]*>\s*<a[^>]*>\s*(.*?)\s*</a>#s', $grid[0] ?? '', $matches);

    return array_map(trim(...), $matches[1]);
}

it('shows every brand with published products as a link to its products', function (): void {
    $html = $this->get(route('brands'))->assertOk()->getContent();

    expect($html)
        ->toContain('data-brand="safety-jogger"')
        ->toContain('data-brand="amblers"')
        ->toContain('href="'.route('brands.show', 'safety-jogger').'"');
});

it('shows each tile on white and takes a faint teal tint on hover, like the home page strip', function (): void {
    $html = $this->get(route('brands'))->assertOk()->getContent();

    // The link has its attributes on separate lines, and an Alpine :class before the plain class, so match the plain one.
    // The page's own tiles, not the brand logos in the header's Products menu.
    preg_match('#<main.*?</main>#s', $html, $main);
    preg_match_all('#<a\s+href="[^"]*/brands/[^"]*"[^>]*?\sclass="([^"]*)"#s', $main[0] ?? '', $tiles);

    expect($tiles[1])->not->toBeEmpty();

    foreach ($tiles[1] as $classes) {
        expect($classes)->toContain('bg-white')->toContain('hover:bg-brand-teal-light')->not->toContain('bg-border/40')->not->toContain('hover:bg-surface-muted');
    }
});

/** The popular brands section of /brands. */
function popularBrandsSection(string $html): string
{
    preg_match('#<section[^>]*data-brands-popular.*?</section>#s', $html, $section);

    return $section[0] ?? '';
}

it('shows the most popular brands first, in a row of their own, with the most products first', function (): void {
    $html = $this->get(route('brands'))->assertOk()->getContent();
    $popular = popularBrandsSection($html);

    preg_match_all('#<li[^>]*data-brand="([^"]+)".*?data-brand-count[^>]*>\s*(\d+)\s*</span>#s', $popular, $matches);
    $counts = array_map(intval(...), $matches[2]);

    expect($popular)->toContain('Popular brands')
        ->and(count($counts))->toBeGreaterThan(0)->toBeLessThanOrEqual(10)
        ->and($counts)->toBe(collect($counts)->sortDesc()->values()->all())
        // The row comes before the A to Z list.
        ->and(strpos($html, 'data-brands-popular'))->toBeLessThan(strpos($html, 'data-brands-all'));
});

it('lists every brand again in A to Z groups, with a jump bar linking to each letter', function (): void {
    $html = $this->get(route('brands'))->assertOk()->getContent();

    preg_match('#data-brands-all.*#s', $html, $all);
    preg_match_all('#data-brand-group="([^"]+)".*?(?=data-brand-group=|$)#s', $all[0], $groups, PREG_SET_ORDER);
    $letters = array_column($groups, 1);

    $expected = collect($letters)->reject(fn ($letter) => $letter === '#')->sort()->values()->when(in_array('#', $letters, true), fn ($list) => $list->push('#'))->all();

    expect($letters)->not->toBeEmpty()->and($letters)->toBe($expected);

    foreach ($groups as [$block, $letter]) {
        $id = $letter === '#' ? 'other' : strtolower($letter);

        expect($html)->toContain('href="#brands-'.$id.'"')->toContain('id="brands-'.$id.'"');

        // Inside a group the names run A to Z (the sr-only label starts with the name).
        preg_match_all('#<span class="sr-only">([^<]+), \d+ products?</span>#', $block, $names);
        expect($names[1])->toBe(collect($names[1])->sort(fn ($a, $b) => strnatcasecmp($a, $b))->values()->all());
    }

    // Every brand of the page is in the A to Z list.
    preg_match_all('#data-brand="([^"]+)"#', $all[0], $inAll);
    preg_match_all('#data-brand="([^"]+)"#', popularBrandsSection($html), $inPopular);

    expect(array_diff($inPopular[1], $inAll[1]))->toBe([]);
});

it('says how many brands there are', function (): void {
    $html = $this->get(route('brands'))->assertOk()->getContent();

    preg_match('#data-brands-total[^>]*>\s*(\d+) brands, ([\d,]+) products#', $html, $total);
    preg_match_all('#data-brand-group=.*?</section>#s', $html, $groups);

    expect($total)->not->toBeEmpty()
        ->and(substr_count(implode('', $groups[0]), 'data-brand="'))->toBe((int) $total[1]);
});

it('has a search box and category chips for the top level categories that have brands', function (): void {
    $html = $this->get(route('brands'))->assertOk()->getContent();

    preg_match('#data-brand-filters.*?data-brand-categories.*?</div>\s*</div>#s', $html, $filters);

    expect($html)->toContain('id="brand-filter"')->toContain('placeholder="Find a brand"')
        ->and($filters[0] ?? '')->toContain('All brands')->toContain('data-brand-category="safety-footwear"')
        ->and($html)->toContain('x-on:click="category = null"');
});

it('tags every tile with the categories its brand sells in, so the chips can filter', function (): void {
    $this->get(route('brands'))->assertOk()
        ->assertViewHas('categoryKeys', fn (array $keys): bool => in_array('safety-footwear', $keys['safety-jogger'] ?? [], true))
        ->assertViewHas('categories', fn (array $categories): bool => in_array('safety-footwear', array_column($categories, 'key'), true));
});

it('shows a bar for the selection with the names, a clear link and the View products button', function (): void {
    $html = $this->get(route('brands'))->assertOk()->getContent();

    preg_match('#class="[^"]*sticky bottom-0[^"]*"\s+data-brand-selection.*?</div>\s*</div>\s*</div>#s', $html, $bar);

    expect($bar[0] ?? '')->toContain('x-text="selectedNames"')->toContain('Clear')->toContain('View products')->toContain('sticky bottom-0')
        ->and($html)->toContain('ring-2 ring-brand-teal');
});

it('shows initials on a circle for a brand without a logo', function (): void {
    $html = $this->get(route('brands'))->assertOk()->getContent();

    preg_match('#<li[^>]*data-brand="maxguard".*?</li>#s', $html, $tile);

    // Maxguard has products and no logo.
    if ($tile !== []) {
        expect($tile[0])->toContain('rounded-full')->toContain('background-color:')->not->toContain('<img');
    }

    expect($html)->not->toContain('line-clamp-3 break-words px-2');
});

it('shows a Lunar brand under the storefront brand it belongs to', function (): void {
    // The fixture brand "Amblers Safety" is a member of the storefront brand Amblers.
    expect(StorefrontBrand::query()->where('slug', 'amblers')->sole()->members->pluck('name')->all())
        ->toContain('Amblers Safety');

    $html = $this->get(route('brands.show', 'amblers'))->assertOk()->getContent();

    expect(brandGridNames($html))->toContain('FS9', 'FS65')->not->toContain('LIGERO')
        ->and($html)->toContain('<h1')->toContain('Amblers');
});

it('lists several brands together on one page', function (): void {
    $html = $this->get(route('brands.show', 'amblers,safety-jogger'))->assertOk()->getContent();

    expect(brandGridNames($html))->toContain('FS9', 'LIGERO');
});

it('gives each selection one URL: sorted, lower case, no repeats', function (string $given): void {
    $this->get('/brands/'.$given.'?sort=price-asc')
        ->assertStatus(301)
        ->assertRedirect(route('brands.show', 'amblers,safety-jogger').'?sort=price-asc');
})->with(['safety-jogger,amblers', 'Amblers,Safety-Jogger', 'amblers,safety-jogger,amblers']);

it('returns 404 for an unknown brand', function (): void {
    $this->get('/brands/not-a-brand')->assertNotFound();
    $this->get('/brands/amblers,not-a-brand')->assertNotFound();
});

it('keeps filters inside the chosen brands', function (): void {
    // Centek is not one of the chosen brands, so filtering on it finds nothing.
    $html = $this->get(route('brands.show', 'amblers').'?brand[0]=Centek')->assertOk()->getContent();

    expect(brandGridNames($html))->toBe([]);
});

it('points the canonical at the unfiltered brand page', function (): void {
    $this->get(route('brands.show', 'amblers').'?sort=price-asc')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('brands.show', 'amblers').'">', false);
});

it('puts the gradient card on every brand tile', function (): void {
    $html = $this->get(route('brands'))->assertOk()->getContent();
    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($html)->toContain('brand-card')
        ->and($css)->toContain('.brand-card')->toContain('radial-gradient');
});

it('has brand logos on a transparent background, so the card shows behind them', function (): void {
    $opaque = [];

    foreach (glob(public_path('images/brands/*.png')) as $file) {
        $image = imagecreatefrompng($file);
        $corner = imagecolorat($image, 0, 0);

        // GD alpha runs from 0 (opaque) to 127 (transparent). The originals keep a margin, so a corner that is not transparent is a painted background (the trimmed copies run edge to edge and are not checked).
        if ((($corner >> 24) & 127) !== 127) {
            $opaque[] = basename($file);
        }
    }

    expect($opaque)->toBe([]);
});

it('has a Blackrock brand record that covers the Lunar brand the importer creates, with its logo', function (): void {
    Brand::query()->firstOrCreate(['name' => 'Blackrock']);

    (new StorefrontBrandSeeder)->run();

    $brand = StorefrontBrand::query()->where('slug', 'blackrock')->sole();

    expect($brand->name)->toBe('Blackrock')
        ->and($brand->logo_path)->toBe('images/brands/blackrock.png')
        ->and(public_path($brand->logo_path))->toBeFile()
        ->and(public_path('images/brands/trimmed/blackrock.png'))->toBeFile()
        ->and($brand->members->pluck('name')->all())->toBe(['Blackrock']);
});
