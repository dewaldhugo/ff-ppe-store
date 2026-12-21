<?php

declare(strict_types=1);

use App\Domain\Catalogue\Menu\CategoryMenu;
use App\Domain\Catalogue\Menu\MenuPanel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Lunar\FieldTypes\Text;
use Lunar\FieldTypes\TranslatedText;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;
use Lunar\Models\Language;

function addCategory(string $name, string $slug, ?Collection $parent = null, string $group = 'categories'): Collection
{
    $collection = Collection::create([
        'collection_group_id' => CollectionGroup::query()->where('handle', $group)->sole()->id,
        'attribute_data' => ['name' => new TranslatedText(['en' => new Text($name)])],
    ], $parent);

    $collection->urls()->create(['slug' => $slug, 'default' => true, 'language_id' => Language::getDefault()->id]);

    return $collection;
}

/**
 * The columns of the Products menu of a rendered page (not the panel under them).
 */
function productsMenu(string $html): string
{
    preg_match('#<ul[^>]*data-menu-categories.*?(?=data-menu-panel|</nav>)#s', $html, $menu);

    return $menu[0] ?? '';
}

/**
 * The menu's top-level category with this URL path, from the cached tree.
 *
 * @return array{id: int, children: list<array{id: int, name: string, url: string}>}
 */
function menuCategory(string $path): array
{
    foreach (app(CategoryMenu::class)->tree() as $category) {
        if ($category['url'] === route('category', $path)) {
            return $category;
        }
    }

    throw new RuntimeException("No menu category {$path}.");
}

it('lists the categories collection tree, with children, in the Products menu', function (): void {
    $html = $this->get(route('shop'))->getContent();
    $menu = productsMenu($html);

    // Every top-level category is a column. A sub-category is listed only while it has a published product (the fixture catalogue
    // has products in four of them), so the empty ones are left out of the menu, though the drawer and the footer still list them.
    $listed = [
        'safety-footwear', 'safety-footwear/safety-boots', 'safety-footwear/safety-shoes', 'safety-footwear/occupational-footwear',
        'non-safety-footwear', 'non-safety-footwear/casual-footwear',
        'apparel', 'ppe-gear', 'accessories',
    ];
    $left = ['safety-footwear/safety-trainers', 'safety-footwear/safety-wellingtons', 'safety-footwear/metal-free-metatarsal', 'non-safety-footwear/wellingtons'];

    foreach ($listed as $path) {
        expect($menu)->toContain('href="'.route('category', $path).'"');
    }

    foreach ($left as $path) {
        expect($menu)->not->toContain('href="'.route('category', $path).'"')
            ->and($html)->toContain('href="'.route('category', $path).'"');
    }

    // The retired categories are gone from the menu.
    foreach (['slippers', 'plimsolls', 'sandals-summer-shoes'] as $retired) {
        expect($menu)->not->toContain('non-safety-footwear/'.$retired);
    }

    // Children sit under their parent; ranges are not categories.
    preg_match('#href="'.preg_quote(route('category', 'safety-footwear'), '#').'".*?data-menu-children>(.*?)</ul>#s', $menu, $children);

    expect($children[1])->toContain(route('category', 'safety-footwear/safety-boots'))
        // A sub-category with no published product (the fixtures have none in Safety Trainers) is not listed.
        ->and($children[1])->toContain('Safety Boots')->not->toContain('Safety Trainers')
        ->and($menu)->not->toContain('href="'.route('category', 'clearance').'"');
});

it('puts the same categories in the drawer, the footer and the products grid', function (): void {
    $html = $this->get(route('shop'))->getContent();

    // The drawer's lists are nested, so it runs to the end of its navigation.
    foreach (['data-drawer-categories' => '</nav>', 'data-footer-categories' => '</ul>', 'data-category-grid' => '</ul>'] as $marker => $end) {
        preg_match('#'.$marker.'.*?'.preg_quote($end, '#').'#s', $html, $list);

        foreach (app(CategoryMenu::class)->tree() as $category) {
            expect($list[0] ?? '')->toContain('href="'.$category['url'].'"', $marker);
        }
    }
});

it('updates when a collection is added, renamed, moved or deleted', function (): void {
    // Warm the cache first, so what follows proves it was cleared.
    expect(productsMenu($this->get(route('shop'))->getContent()))->not->toContain('Test Hi-Vis');

    $added = addCategory('Test Hi-Vis', 'test-hi-vis');

    expect(productsMenu($this->get(route('shop'))->getContent()))->toContain('Test Hi-Vis')
        ->and($this->get(route('home'))->getContent())->toContain('href="'.route('category', 'test-hi-vis').'"');

    // A child appears under its parent.
    $child = addCategory('Test Jackets', 'test-jackets', $added);

    // A sub-category with no published product is left out of the Products menu, but the drawer and the footer list it at once.
    $page = $this->get(route('shop'))->getContent();

    expect(productsMenu($page))->not->toContain('Test Jackets')
        ->and($page)->toContain('Test Jackets');

    // A rename.
    $added->update(['attribute_data' => ['name' => new TranslatedText(['en' => new Text('Test Visibility')])]]);

    expect(productsMenu($this->get(route('shop'))->getContent()))->toContain('Test Visibility')->not->toContain('Test Hi-Vis');

    // A change to the URL slug alone.
    $added->defaultUrl->update(['slug' => 'test-visibility']);

    expect(productsMenu($this->get(route('shop'))->getContent()))->toContain(route('category', 'test-visibility'));

    // A deletion.
    $child->delete();
    $added->delete();

    $page = $this->get(route('shop'))->getContent();

    expect(productsMenu($page))->not->toContain('Test Visibility')->not->toContain('Test Jackets')
        ->and($page)->not->toContain('Test Jackets');
});

it('does not list a collection from another group', function (): void {
    addCategory('Spring Offers', 'spring-offers', group: 'ranges');

    expect(productsMenu($this->get(route('shop'))->getContent()))->not->toContain('Spring Offers');
});

it('builds the menu once and then serves it from the cache', function (): void {
    CategoryMenu::forget();
    $menu = app(CategoryMenu::class);

    DB::enableQueryLog();
    $menu->tree();
    $first = count(DB::getQueryLog());
    DB::flushQueryLog();

    $again = $menu->tree();

    expect($first)->toBeGreaterThan(0)
        ->and(DB::getQueryLog())->toBe([])
        ->and($again)->not->toBeEmpty();

    DB::disableQueryLog();
});

it('gives the mobile drawer the dialog and disclosure attributes screen readers need', function (): void {
    $html = $this->get(route('shop'))->getContent();

    // The button that opens it.
    preg_match('#<button[^>]*aria-controls="mobile-menu"[^>]*>#s', $html, $open);

    expect($open[0])->toContain('aria-label="Open menu"')
        ->and($open[0])->toContain('aria-expanded="false"')
        ->and($open[0])->toContain('x-bind:aria-expanded="drawer.toString()"');

    // The drawer is a modal dialog, labelled, with focus trapped while it is open.
    preg_match('#<div\s+id="mobile-menu"[^>]*>#s', $html, $drawer);

    expect($drawer[0])->toContain('role="dialog"')
        ->and($drawer[0])->toContain('aria-modal="true"')
        ->and($drawer[0])->toContain('aria-label="Menu"')
        ->and($drawer[0])->toContain('x-trap.noscroll="drawer"');

    // Esc closes it and, for the Products menu, returns focus to its button.
    expect($html)->toContain('x-on:keydown.escape.window="if (mega) { mega = false; $refs.productsButton.focus(); } drawer = false;"')
        ->and($html)->toContain('aria-label="Close menu"')
        ->and($html)->toContain('<nav aria-label="Mobile"');

    // Every nested disclosure button controls a list that exists, and starts collapsed.
    preg_match_all('#<button[^>]*aria-controls="(drawer-category-\d+)"[^>]*>#s', $html, $buttons);

    expect($buttons[1])->not->toBeEmpty();

    foreach ($buttons[0] as $index => $button) {
        expect($button)->toContain('aria-expanded="false"')
            ->and($button)->toContain('x-bind:aria-expanded="open.toString()"')
            ->and($html)->toContain('id="'.$buttons[1][$index].'"');
    }
});

it('gives the desktop Products button the same disclosure attributes', function (): void {
    $html = $this->get(route('shop'))->getContent();

    preg_match('#<button[^>]*data-products-button[^>]*>#s', $html, $button);

    expect($button[0])->toContain('aria-controls="products-menu"')
        ->and($button[0])->toContain('aria-expanded="false"')
        ->and($button[0])->toContain('x-ref="productsButton"')
        ->and($html)->toContain('id="products-menu"')
        ->and($html)->toContain('x-on:click.outside="mega = false"');
});

it('gives the mobile drawer the All products link first, like the desktop Products menu', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#data-drawer-categories>\s*(?:\{\{.*?\}\}\s*)?<li>(.*?)</li>#s', $html, $first);

    expect($first[1] ?? '')->toContain('href="'.route('shop').'"')->toContain('All products')->toContain('data-drawer-all-products')
        // The desktop Products panel has the same link, above its category list.
        ->and($html)->toMatch('#id="products-menu".*?All products#s');
});

it('separates the main menu items with faint hairline dividers, none before the first', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<nav aria-label="Main".*?</nav>#s', $html, $nav);
    // Only the top-level items: the Products dropdown (its own list of categories) sits later in the same nav.
    $bar = strstr($nav[0] ?? '', 'id="products-menu"', true) ?: ($nav[0] ?? '');
    preg_match_all('#<li(?: class="([^"]*)")?>\s*<(?:a|button)#', $bar, $items, PREG_SET_ORDER);

    $dividers = array_filter(array_map(fn (array $item): bool => str_contains($item[1] ?? '', 'before:w-px'), $items));

    // Every top-level item except Home carries the divider; Home does not.
    expect($items)->not->toBeEmpty()
        ->and($items[0][1] ?? '')->not->toContain('before:')
        ->and(count($dividers))->toBe(count($items) - 1)
        ->and($items[1][1] ?? '')->toContain('before:bg-white/25')->toContain('before:h-4');
});

it('puts the main menu bar on the deep teal, with white links and the current page marked in orange', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<nav aria-label="Main"[^>]*>#', $html, $nav);
    preg_match('#<nav aria-label="Main".*?</nav>#s', $html, $bar);
    preg_match('#<a href="[^"]*" class="([^"]*)"[^>]*aria-current="page"[^>]*>Home</a>#', $bar[0] ?? '', $home);

    expect($nav[0] ?? '')->toContain('bg-brand-teal')
        ->and($home[1] ?? '')->toContain('text-white')->toContain('border-brand-orange')->toContain('bg-brand-teal-active');
});

it('keeps the main menu bar the same height: every item has the same padding and a 4px underline, clear when it is not the current page', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match('#<nav aria-label="Main".*?</nav>#s', $html, $nav);

    expect($nav[0] ?? '')->toContain('border-b-4 px-4 py-3')->toContain('border-transparent')
        ->and(substr_count($nav[0] ?? '', 'border-b-4 px-4 py-3 font-semibold'))->toBeGreaterThan(5);
});

describe('the Products menu columns and panel', function (): void {
    beforeEach(function (): void {
        CategoryMenu::forget();
        Cache::forget(CategoryMenu::COUNTS_KEY);
    });

    it('puts the count after each name, and a count on the heading', function (): void {
        $footwear = menuCategory('safety-footwear');
        $boots = collect($footwear['children'])->firstWhere('url', route('category', 'safety-footwear/safety-boots'));
        Cache::put(CategoryMenu::COUNTS_KEY, [$footwear['id'] => 974, $boots['id'] => 429]);

        $menu = productsMenu($this->get(route('shop'))->getContent());

        expect($menu)->toMatch('#data-menu-heading[^>]*>\s*<span>Safety Footwear</span>\s*<span[^>]*data-count>974</span>#')
            ->and($menu)->toMatch('#<span>Safety Boots</span>\s*<span[^>]*data-count>429</span>#');
    });

    it('lists the sub-categories with the most products when a column has more than the limit, in the admin order, and links to the rest', function (): void {
        config()->set('menu.limit', 2);
        $footwear = menuCategory('safety-footwear');
        $ids = array_column($footwear['children'], 'id');
        // The third and fourth have the most products, so they are the two kept, in the admin panel's order.
        Cache::put(CategoryMenu::COUNTS_KEY, [$ids[0] => 5, $ids[1] => 1, $ids[2] => 30, $ids[3] => 20] + array_fill_keys(array_slice($ids, 4), 2));

        $menu = productsMenu($this->get(route('shop'))->getContent());

        expect($menu)->toContain($footwear['children'][2]['url'])->toContain($footwear['children'][3]['url'])
            ->and($menu)->not->toContain($footwear['children'][0]['url'].'"')
            ->and($menu)->not->toContain($footwear['children'][1]['url'].'"')
            ->and($menu)->toContain('data-menu-view-all')
            ->and(strpos($menu, $footwear['children'][2]['url']))->toBeLessThan(strpos($menu, $footwear['children'][3]['url']));
    });

    it('leaves out a sub-category with no published product while the counts are known, and lists the first ones without counts', function (): void {
        $footwear = menuCategory('safety-footwear');
        $first = $footwear['children'][0];
        $second = $footwear['children'][1];
        Cache::put(CategoryMenu::COUNTS_KEY, [$footwear['id'] => 3, $second['id'] => 3]);

        $menu = productsMenu($this->get(route('shop'))->getContent());

        expect($menu)->toContain($second['url'])->not->toContain($first['url'].'"');

        // No counts (the index is down): the admin order, no numbers, no View all for a column within the limit.
        Cache::put(CategoryMenu::COUNTS_KEY, []);

        $menu = productsMenu($this->get(route('shop'))->getContent());

        expect($menu)->toContain($first['url'])->and($menu)->toContain($second['url'])->not->toContain('data-count');
    });

    it('uses the short name of config/menu.php in the menu and the real name everywhere else', function (): void {
        config()->set('menu.labels', ['safety-boots' => 'Boots Short']);
        CategoryMenu::forget();

        $html = $this->get(route('shop'))->getContent();

        expect(productsMenu($html))->toContain('Boots Short')
            ->and(strstr($html, 'data-footer-categories'))->not->toContain('Boots Short');
    });

    it('has the standards and the brands in a panel under the columns, and the links beside All products', function (): void {
        Cache::put(MenuPanel::BRANDS_KEY, ['brands' => [['slug' => 'acme', 'name' => 'Acme Boots', 'logo' => null, 'url' => route('brands.show', 'acme'), 'tile' => null]], 'total' => 92]);

        $html = $this->get(route('shop'))->getContent();
        preg_match('#data-menu-panel.*?</nav>#s', $html, $panel);

        expect($panel[0] ?? '')->toContain('data-menu-standards')->toContain('S1P')
            ->and($panel[0])->toContain('data-menu-brands')->toContain('Acme Boots')->toContain(route('brands.show', 'acme'))
            ->and($panel[0])->toContain('data-menu-all-brands')->toContain('View all 92 brands')
            ->and($html)->toContain('data-menu-links');

        // The links sit beside All products, above the columns.
        preg_match('#data-menu-links.*?</ul>#s', $html, $links);

        expect($links[0] ?? '')->toContain('href="'.route('wear-trials').'"');
    });

    it('shows a brand listed in menu.panel.brand_tiles as a coloured tile, and the others as plain logos', function (): void {
        config(['menu.panel.brand_tiles' => [
            'acme' => ['background' => '2d2926', 'logo' => 'images/brands/menu/blackrock.png'],
            'ghost' => ['background' => 'FBD504', 'logo' => 'images/brands/menu/missing.png'],
            'bad' => ['background' => 'not-a-colour', 'logo' => 'images/brands/menu/blackrock.png'],
        ]]);

        $brand = fn (string $slug): array => ['slug' => $slug, 'name' => ucfirst($slug), 'logo' => null, 'url' => route('brands.show', $slug), 'tile' => null];
        $panel = app(MenuPanel::class);
        $tile = new ReflectionMethod($panel, 'tile');

        expect($tile->invoke($panel, 'acme'))->toMatchArray(['background' => '2D2926'])
            ->and($tile->invoke($panel, 'acme')['logo'])->toContain('images/brands/menu/blackrock.png')
            ->and($tile->invoke($panel, 'ghost'))->toBeNull()
            ->and($tile->invoke($panel, 'bad'))->toBeNull()
            ->and($tile->invoke($panel, 'other'))->toBeNull();

        Cache::put(MenuPanel::BRANDS_KEY, ['brands' => [['tile' => $tile->invoke($panel, 'acme')] + $brand('acme'), $brand('plain')], 'total' => 2]);

        $html = $this->get(route('shop'))->getContent();
        preg_match('#data-menu-brands.*?</ul>#s', $html, $brands);

        expect(substr_count($brands[0] ?? '', 'data-menu-brand-tile'))->toBe(1)
            ->and($brands[0])->toContain('background-color: #2D2926');
    });
});

it('lists Portwest third in the brands panel, on a light grey tile with a logo made for it', function (): void {
    $tile = config('menu.panel.brand_tiles.portwest');

    expect(array_slice(config('menu.panel.brands'), 0, 3))->toBe(['safety-jogger', 'stanley', 'portwest'])
        ->and($tile['background'])->toBe('E5E7EB')
        ->and(is_file(public_path($tile['logo'])))->toBeTrue()
        ->and(getimagesize(public_path($tile['logo']))['mime'])->toBe('image/png');
});

it('marks each mobile drawer group with a rounded plus in a circle that becomes a minus when open, not a chevron', function (): void {
    $html = $this->get(route('home'))->assertOk()->getContent();

    preg_match_all('#<button[^>]*aria-controls="drawer-category-\d+"[^>]*>.*?</button>#s', $html, $buttons);

    expect($buttons[0])->not->toBeEmpty();

    foreach ($buttons[0] as $button) {
        expect($button)->toContain('data-drawer-toggle-icon')->toContain('<circle')->toContain('stroke-linecap="round"')
            // The upright stroke fades out when the group is open, leaving a minus.
            ->toContain("open && 'scale-y-0 opacity-0'")
            ->not->toContain('rotate-180')->not->toContain('m6 9 6 6 6-6');
    }
});
