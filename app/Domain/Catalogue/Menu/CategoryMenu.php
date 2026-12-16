<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Menu;

use App\Domain\Catalogue\Keys\CatalogueKeys;
use App\Domain\Catalogue\Keys\KeyType;
use App\Domain\Catalogue\Search\CatalogueSearch;
use App\Domain\Catalogue\Urls\CategoryUrl;
use Illuminate\Support\Facades\Cache;
use Lunar\Models\Collection;
use Lunar\Models\CollectionGroup;

/**
 * The `categories` collection group as the storefront menu: top-level
 * collections with their children, in the order set in the admin panel.
 *
 * The one source for the header menu, the mobile drawer, the footer and the
 * category grids. Nothing is hard-coded: a collection added, renamed, moved
 * or deleted in the admin panel appears here. The result is cached, and the
 * cache is cleared by the observers registered in AppServiceProvider
 * whenever a collection, its URL or its group changes.
 */
final class CategoryMenu
{
    /** Bump the suffix whenever the shape of `tree()` changes, so a stale cached copy is never read. */
    public const string CACHE_KEY = 'storefront.category_menu.v4';

    public const string COUNTS_KEY = 'storefront.category_counts.v1';

    public function __construct(private readonly CategoryUrl $urls) {}

    /**
     * Published products per collection id, for the counters in the menu.
     * Cached briefly because products change far more often than the tree;
     * a search outage gives no counts rather than a broken page.
     *
     * @return array<int, int>
     */
    public function counts(): array
    {
        try {
            return Cache::remember(self::COUNTS_KEY, now()->addMinutes(10), fn (): array => app(CatalogueSearch::class)->collectionCounts());
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * The Products menu's columns: each top-level category with at most `menu.limit` of its sub-categories, the ones with the most
     * published products (in the admin panel's order), and whether there are more to see. While the counts are not available the
     * first ones in the admin panel's order are listed; with counts, a sub-category with no published product is left out.
     *
     * @return list<array{id: int, name: string, label: string, url: string, count: int|null, more: bool, children: list<array{id: int, name: string, label: string, url: string, count: int|null}>}>
     */
    public function columns(): array
    {
        $counts = $this->counts();
        $known = $counts !== [];
        $limit = max(1, (int) config('menu.limit', 8));
        $columns = [];

        foreach ($this->tree() as $category) {
            $children = array_map(
                fn (array $child): array => [...$child, 'count' => $known ? ($counts[$child['id']] ?? 0) : null],
                $category['children'],
            );

            if ($known) {
                $children = array_values(array_filter($children, fn (array $child): bool => $child['count'] > 0));
            }

            $more = count($children) > $limit;

            if ($more) {
                $ranked = array_keys($children);

                // usort is stable, so equal counts stay in the admin panel's order.
                usort($ranked, fn (int $a, int $b): int => ($children[$b]['count'] ?? 0) <=> ($children[$a]['count'] ?? 0));

                $keep = $known ? array_flip(array_slice($ranked, 0, $limit)) : array_flip(range(0, $limit - 1));
                $children = array_values(array_intersect_key($children, $keep));
            }

            $columns[] = [
                'id' => $category['id'],
                'name' => $category['name'],
                'label' => $category['label'],
                'url' => $category['url'],
                'count' => $known ? ($counts[$category['id']] ?? 0) : null,
                'more' => $more,
                'children' => $children,
            ];
        }

        return $columns;
    }

    /**
     * @return list<array{id: int, name: string, label: string, url: string, handle: string|null, children: list<array{id: int, name: string, label: string, url: string, handle: string|null}>}>
     */
    public function tree(): array
    {
        // Cleared by observers on every change. The time limit only covers a change
        // that bypasses model events, such as a raw tree rebuild.
        return Cache::remember(self::CACHE_KEY, now()->addHours(6), fn (): array => $this->build());
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return list<array{id: int, name: string, label: string, url: string, handle: string|null, children: list<array{id: int, name: string, label: string, url: string, handle: string|null}>}>
     */
    private function build(): array
    {
        $group = CollectionGroup::query()->where('handle', 'categories')->first();

        if ($group === null) {
            return [];
        }

        $tree = Collection::query()
            ->where('collection_group_id', $group->id)
            ->with('defaultUrl')
            ->defaultOrder()
            ->get()
            ->toTree();

        // A collection without a default URL has no page, so it is left out.
        $item = function (Collection $collection): ?array {
            $url = $this->urls->for($collection);

            if ($url === null) {
                return null;
            }

            $name = (string) $collection->translateAttribute('name');
            $handle = CatalogueKeys::handleFor(KeyType::Collection, $collection);

            return [
                'id' => $collection->id,
                'name' => $name,
                // The menu's own, shorter name where config/menu.php gives one.
                'label' => (string) (config('menu.labels')[$handle] ?? $name),
                'url' => $url,
                'handle' => $handle,
            ];
        };

        $menu = [];

        foreach ($tree as $collection) {
            $entry = $item($collection);

            if ($entry === null) {
                continue;
            }

            $menu[] = [
                ...$entry,
                'children' => $collection->children->map($item)->filter()->values()->all(),
            ];
        }

        return $menu;
    }
}
