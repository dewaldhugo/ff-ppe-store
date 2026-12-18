<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Catalogue\Brands\BrandCategories;
use App\Domain\Catalogue\Menu\CategoryMenu;
use App\Domain\Catalogue\Menu\MenuPanel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Forgets the cached Products menu: the category tree (6 hours), the product counts on it and the brand tiles and
 * their categories (10 minutes each), so the next page builds them again from the database and the search index. Run it
 * after a bulk change that bypasses model events, such as `catalogue:remove-brands`. Only these keys are forgotten:
 * sessions, carts and every other cache entry are left alone, unlike `cache:clear`.
 */
final class RefreshMenu extends Command
{
    protected $signature = 'catalogue:refresh-menu';

    protected $description = 'Forget the cached Products menu, its product counts and the brand tiles, so they are rebuilt';

    public function handle(): int
    {
        $keys = [
            CategoryMenu::CACHE_KEY,
            CategoryMenu::COUNTS_KEY,
            MenuPanel::BRANDS_KEY,
            BrandCategories::CACHE_KEY,
        ];

        foreach ($keys as $key) {
            Cache::forget($key);
        }

        $this->components->info('Forgot '.count($keys).' cached menu entries. The next page load rebuilds them.');

        return self::SUCCESS;
    }
}
