<?php

declare(strict_types=1);

use App\Domain\Catalogue\Brands\BrandCategories;
use App\Domain\Catalogue\Menu\CategoryMenu;
use App\Domain\Catalogue\Menu\MenuPanel;
use Illuminate\Support\Facades\Cache;

// catalogue:refresh-menu forgets the cached Products menu, its counts and the brand tiles, and nothing else.

it('forgets the menu, its counts and the brand tiles, and leaves other cache entries alone', function (): void {
    $menuKeys = [CategoryMenu::CACHE_KEY, CategoryMenu::COUNTS_KEY, MenuPanel::BRANDS_KEY, BrandCategories::CACHE_KEY];

    foreach ($menuKeys as $key) {
        Cache::put($key, ['stale'], 600);
    }

    Cache::put('something.else', 'kept', 600);

    $this->artisan('catalogue:refresh-menu')->assertSuccessful();

    foreach ($menuKeys as $key) {
        expect(Cache::has($key))->toBeFalse();
    }

    expect(Cache::get('something.else'))->toBe('kept');
});
