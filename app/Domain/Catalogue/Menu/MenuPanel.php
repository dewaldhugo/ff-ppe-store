<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Menu;

use App\Domain\Catalogue\Brands\BrandDirectory;
use App\Domain\Catalogue\Home\HomeStandardChips;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Throwable;

/**
 * What the Products menu shows under its columns (config/menu.php): the "Shop by standard" chips of the home page, the brands with
 * named in config/menu.php as logos, and a few links. Brand counts come from the search index, so the brands are cached briefly like the
 * menu counts, and an index that cannot be reached leaves the brands out (and reports the error) rather than breaking a page.
 */
final class MenuPanel
{
    public const string BRANDS_KEY = 'storefront.menu_brands.v3';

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
     * A brand with an entry in `menu.panel.brand_tiles` (and its logo file) has a `tile`: the background colour to show it on, and
     * the logo made for that background. Without one it is a plain logo.
     *
     * @return list<array{slug: string, name: string, logo: string|null, url: string, tile: array{background: string, logo: string}|null}>
     */
    public function brands(): array
    {
        return $this->directory()['brands'];
    }

    /**
     * How many brands /brands lists (those with a published product), for the "View all N brands" link; 0 when unknown.
     */
    public function brandTotal(): int
    {
        return $this->directory()['total'];
    }

    /**
     * @return array{brands: list<array{slug: string, name: string, logo: string|null, url: string, tile: array{background: string, logo: string}|null}>, total: int}
     */
    private function directory(): array
    {
        try {
            return Cache::remember(self::BRANDS_KEY, now()->addMinutes(10), function (): array {
                $all = $this->brands->withProducts();
                $bySlug = [];

                foreach ($all as $tile) {
                    $bySlug[$tile->slug] = $tile;
                }

                $brands = [];

                // Every brand named in the config is shown and linked, whether or not this database has products for it (the page
                // of a brand with none is simply empty).
                foreach ((array) config('menu.panel.brands', []) as $slug) {
                    $slug = (string) $slug;
                    $known = $bySlug[$slug] ?? null;
                    $brands[] = ['slug' => $slug, 'name' => $known->name ?? Str::headline($slug), 'logo' => $known->logoUrl ?? null, 'url' => route('brands.show', $slug), 'tile' => $this->tile($slug)];
                }

                return ['brands' => $brands, 'total' => count($all)];
            });
        } catch (Throwable $e) {
            report($e);

            return ['brands' => [], 'total' => 0];
        }
    }

    /**
     * @return array{background: string, logo: string}|null
     */
    private function tile(string $slug): ?array
    {
        $tile = config('menu.panel.brand_tiles')[$slug] ?? null;

        if (! is_array($tile) || preg_match('/^[0-9A-Fa-f]{6}$/', (string) ($tile['background'] ?? '')) !== 1 || ! is_file(public_path((string) ($tile['logo'] ?? '')))) {
            return null;
        }

        return ['background' => strtoupper((string) $tile['background']), 'logo' => asset((string) $tile['logo']).'?v='.filemtime(public_path((string) $tile['logo']))];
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
