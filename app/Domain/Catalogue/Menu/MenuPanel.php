<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Menu;

use App\Domain\Catalogue\Brands\BrandDirectory;
use App\Domain\Catalogue\Home\HomeStandardChips;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * What the Products menu shows under its columns (config/menu.php): the "Shop by standard" chips of the home page, the brands with
 * the most products as logos, and a few links. Brand counts come from the search index, so the brands are cached briefly like the
 * menu counts, and an index that cannot be reached leaves the brands out (and reports the error) rather than breaking a page.
 */
final class MenuPanel
{
    public const string BRANDS_KEY = 'storefront.menu_brands.v1';

    public function __construct(private readonly HomeStandardChips $chips, private readonly BrandDirectory $brands) {}

    /**
     * @return list<array{label: string, url: string}>
     */
    public function standards(): array
    {
        try {
            return array_values(array_map(
                fn (array $chip): array => ['label' => $chip['label'], 'url' => $chip['url']],
                array_filter($this->chips->chips(), fn (array $chip): bool => $chip['url'] !== ''),
            ));
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * @return list<array{slug: string, name: string, logo: string|null, url: string}>
     */
    public function brands(): array
    {
        try {
            return Cache::remember(self::BRANDS_KEY, now()->addMinutes(10), function (): array {
                $limit = max(0, (int) config('menu.panel.brands_limit', 6));
                $brands = [];

                foreach (array_slice($this->brands->withProducts(), 0, $limit) as $tile) {
                    $brands[] = ['slug' => $tile->slug, 'name' => $tile->name, 'logo' => $tile->logoUrl, 'url' => route('brands.show', $tile->slug)];
                }

                return $brands;
            });
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * @return list<array{label: string, url: string}>
     */
    public function links(): array
    {
        $links = [];

        foreach ((array) config('menu.panel.links', []) as $link) {
            if (Route::has((string) $link['route'])) {
                $links[] = ['label' => (string) $link['label'], 'url' => route((string) $link['route'])];
            }
        }

        return $links;
    }
}
