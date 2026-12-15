<?php

declare(strict_types=1);

namespace App\Domain\Cart;

use App\Domain\Catalogue\Collections\CategoryTree;
use App\Domain\Catalogue\Keys\CatalogueKeys;
use App\Domain\Catalogue\Keys\KeyType;
use App\Domain\Catalogue\Search\CatalogueSearch;
use App\Domain\Catalogue\Search\ListingQuery;
use App\Domain\Catalogue\Urls\ProductBreadcrumbs;
use Lunar\Models\Product;
use Throwable;

/**
 * What goes with a product, by category: socks and insoles with footwear, a hard hat with eye protection, gloves with a jacket. The
 * rules are category handles (CategoryTree), so they hold whichever vendor's product is in the cart. Each rule lists the categories
 * to offer, best match first. A product in a category with no rule has no complements (the related products take over).
 */
final class Complements
{
    /** Leaf category handle => the leaf categories that go with it, best match first. */
    public const array RULES = [
        'jackets-fleeces' => ['gloves', 'hats-beanies-scarves', 'base-layers', 'trousers-shorts'],
        'trousers-shorts' => ['tshirts-polos-shirts', 'jackets-fleeces', 'socks', 'safety-boots'],
        'tshirts-polos-shirts' => ['trousers-shorts', 'jackets-fleeces', 'hats-beanies-scarves'],
        'sweatshirts-hoodies' => ['trousers-shorts', 'hats-beanies-scarves', 'gloves'],
        'activewear-loungewear' => ['socks', 'base-layers', 'hats-beanies-scarves'],
        'base-layers' => ['socks', 'jackets-fleeces', 'gloves', 'hats-beanies-scarves'],
        'coveralls' => ['gloves', 'safety-boots', 'hard-hats-helmets', 'eye-face-protection'],
        'high-visibility' => ['safety-boots', 'gloves', 'hard-hats-helmets', 'eye-face-protection'],
        'waterproof-weather-protection' => ['safety-boots', 'gloves', 'hats-beanies-scarves'],
        'flame-retardant-arc-flash' => ['gloves', 'safety-boots', 'hard-hats-helmets', 'eye-face-protection'],
        'gloves' => ['eye-face-protection', 'hard-hats-helmets', 'jackets-fleeces'],
        'eye-face-protection' => ['gloves', 'hard-hats-helmets', 'hearing-protection'],
        'hard-hats-helmets' => ['eye-face-protection', 'hearing-protection', 'gloves'],
        'hearing-protection' => ['eye-face-protection', 'hard-hats-helmets', 'respiratory-protection'],
        'respiratory-protection' => ['eye-face-protection', 'gloves', 'hard-hats-helmets'],
        'fall-protection' => ['hard-hats-helmets', 'gloves', 'safety-boots'],
        'overshoes' => ['safety-boots', 'socks'],
        'first-aid-medical' => ['gloves', 'eye-face-protection'],
        'knee-protection' => ['trousers-shorts', 'gloves', 'safety-boots'],
        'other-ppe' => ['gloves', 'eye-face-protection'],
        'socks' => ['insoles-laces-shoe-care', 'safety-boots', 'safety-shoes'],
        'hats-beanies-scarves' => ['gloves', 'jackets-fleeces', 'socks'],
        'insoles-laces-shoe-care' => ['socks', 'safety-boots', 'safety-shoes'],
        'bags-wallets' => ['hats-beanies-scarves', 'gloves'],
        'sunglasses' => ['hats-beanies-scarves', 'eye-face-protection'],
        'other-accessories' => ['gloves', 'socks'],
    ];

    /** What every footwear category goes with. */
    public const array FOOTWEAR = ['socks', 'insoles-laces-shoe-care'];

    public function __construct(
        private readonly CatalogueSearch $search,
        private readonly ProductBreadcrumbs $categories,
    ) {}

    /** @return list<string> Category handles that go with the category, best match first. */
    public static function categoriesFor(string $leafHandle): array
    {
        if (CategoryTree::isFootwear($leafHandle)) {
            return self::FOOTWEAR;
        }

        return self::RULES[$leafHandle] ?? [];
    }

    /**
     * In-stock product ids from the complementary categories, one from each in turn so the choice is spread across them. The peers
     * start after the product's own id and wrap round, so the same few are not offered every time.
     *
     * @return list<int>
     */
    public function for(Product $product, int $limit = 6): array
    {
        $category = $this->categories->deepestCategory($product);
        $handle = $category === null ? null : CatalogueKeys::handleFor(KeyType::Collection, $category);

        if ($handle === null) {
            return [];
        }

        $lists = [];

        foreach (self::categoriesFor($handle) as $target) {
            try {
                $result = $this->search->search(new ListingQuery(collectionId: CatalogueKeys::collection($target)->id, inStockOnly: true, perPage: 24));
            } catch (Throwable $e) {
                report($e);

                continue;
            }

            $ids = array_values(array_filter($result->productIds, fn (int $id): bool => $id !== $product->id));
            sort($ids);
            $lists[] = [...array_filter($ids, fn (int $id): bool => $id > $product->id), ...array_filter($ids, fn (int $id): bool => $id < $product->id)];
        }

        $picked = [];

        for ($i = 0; count($picked) < $limit && $i < 24; $i++) {
            foreach ($lists as $list) {
                $list = array_values($list);

                if (isset($list[$i]) && ! in_array($list[$i], $picked, true) && count($picked) < $limit) {
                    $picked[] = $list[$i];
                }
            }
        }

        return $picked;
    }
}
