<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Related;

use App\Domain\Catalogue\Search\CatalogueSearch;
use App\Domain\Catalogue\Urls\ProductBreadcrumbs;
use Lunar\Models\Product;
use Throwable;

/**
 * Which products the product page offers as "Related products": the ones that are most like it in what they do,
 * not just the ones that sit beside it in the same category.
 *
 * 1. The vendors' own links come first: Lunar's native `cross-sell` associations (data contract, Products), published
 *    products only, at most CROSS_SELL of them, so the vendor's list cannot fill the whole row.
 * 2. The rest is chosen from the search index (one request, in-stock published products only). The candidates are the
 *    products under the same top-level category that are in the product's own category or share its safety class,
 *    features, standards or toe cap. Each is scored on the attributes below (SCORES, highest first: the safety class,
 *    the features, the category, the standards), and the six are picked one at a time with a penalty for brands
 *    already chosen, so one brand takes every place only when it really is the closest match.
 * 3. Ties go to the products after this product's own id, wrapping round, so the products of one category do not all
 *    point at the same first few.
 *
 * When the index cannot be reached the vendors' links are shown alone (and the error reported) rather than taking
 * the product page down. Nothing here reads the vendor tables.
 */
final class RelatedProductIds
{
    /** The most products ever shown: six, two rows of three. */
    public const int MAXIMUM = 6;

    /** Kept for the cart page, which counts on the same size. */
    public const int MINIMUM = 6;

    /** The vendor's own links keep at most this many places, so at least three are chosen by what the products share. */
    public const int CROSS_SELL = 3;

    /**
     * What each attribute is worth when two products share it. Lists (features, standards, industries) are worth their
     * weight when every value is shared and a share of it otherwise (Dice coefficient: twice the values in common over
     * the values of both). A product with no value for an attribute earns nothing from it.
     */
    public const array SCORES = [
        'features' => 5.0,
        'safety_class' => 4.0,
        'category' => 4.0,
        'standards' => 2.5,
        'industries' => 2.0,
        'toecap' => 1.5,
        'cut' => 1.5,
        'gender' => 1.0,
    ];

    /** Taken off a candidate's score for each product of its brand already chosen (this product counts as one). */
    public const float BRAND_PENALTY = 1.5;

    public function __construct(
        private readonly CatalogueSearch $search,
        private readonly ProductBreadcrumbs $categories,
    ) {}

    /**
     * Product ids in display order. Published status is checked again when they are loaded.
     *
     * @return list<int>
     */
    public function for(Product $product): array
    {
        $ids = $this->crossSell($product);

        if (count($ids) >= self::MAXIMUM) {
            return $ids;
        }

        return [...$ids, ...$this->similar($product, $ids, self::MAXIMUM - count($ids))];
    }

    /**
     * @return list<int>
     */
    private function crossSell(Product $product): array
    {
        $linked = $product->associations()->crossSell()->pluck('product_target_id')
            ->map(fn ($id): int => (int) $id)
            ->reject(fn (int $id): bool => $id === $product->id)
            ->unique()
            ->values();

        if ($linked->isEmpty()) {
            return [];
        }

        $published = Product::query()->whereIn('id', $linked)->where('status', 'published')->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return $linked->filter(fn (int $id): bool => in_array($id, $published, true))->take(self::CROSS_SELL)->values()->all();
    }

    /**
     * @param  list<int>  $exclude  Already chosen.
     * @return list<int>
     */
    private function similar(Product $product, array $exclude, int $count): array
    {
        $category = $this->categories->deepestCategory($product);

        if ($category === null) {
            return [];
        }

        $mine = $this->traits($product);
        $root = $category->ancestors->first() ?? $category;

        try {
            $candidates = $this->search->relatedCandidates(
                rootId: $root->id,
                categoryId: $category->id,
                safetyClasses: $mine['safety_class'] === null ? [] : self::classFamily($mine['safety_class']),
                features: $mine['features'],
                standards: $this->standardValues($product),
                toecap: $mine['toecap'],
            );
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $scored = [];

        foreach ($candidates as $candidate) {
            if ($candidate['id'] === $product->id || in_array($candidate['id'], $exclude, true)) {
                continue;
            }

            $scored[$candidate['id']] = [
                'id' => $candidate['id'],
                'brand' => $candidate['brand'],
                'score' => $this->score($mine, $candidate, $category->id),
                // After this product's own id first, then wrapping round.
                'order' => $candidate['id'] > $product->id ? 0 : 1,
            ];
        }

        return $this->pick(array_values($scored), $count, $mine['brand']);
    }

    /**
     * Greedy choice: the best adjusted score each time, where a candidate loses BRAND_PENALTY for every product of its
     * brand already chosen (this product counts as one).
     *
     * @param  list<array{id: int, brand: ?string, score: float, order: int}>  $pool
     * @return list<int>
     */
    private function pick(array $pool, int $count, ?string $ownBrand): array
    {
        $brands = $ownBrand === null ? [] : [$ownBrand => 1];
        $chosen = [];

        while (count($chosen) < $count && $pool !== []) {
            $best = null;

            foreach ($pool as $position => $candidate) {
                $adjusted = $candidate['score'] - self::BRAND_PENALTY * ($candidate['brand'] === null ? 0 : ($brands[$candidate['brand']] ?? 0));

                if ($best === null
                    || $adjusted > $best['adjusted']
                    || ($adjusted === $best['adjusted'] && [$candidate['order'], $candidate['id']] < [$best['order'], $best['id']])) {
                    $best = ['position' => $position, 'adjusted' => $adjusted, 'order' => $candidate['order'], 'id' => $candidate['id']];
                }
            }

            $picked = $pool[$best['position']];
            unset($pool[$best['position']]);

            $chosen[] = $picked['id'];

            if ($picked['brand'] !== null) {
                $brands[$picked['brand']] = ($brands[$picked['brand']] ?? 0) + 1;
            }
        }

        return $chosen;
    }

    /**
     * @param  array{safety_class: ?string, standards: list<string>, features: list<string>, toecap: ?string, cut: ?string, gender: ?string, industries: list<string>}  $mine
     * @param  array{safety_class: ?string, standards: list<string>, features: list<string>, toecap: ?string, cut: ?string, gender: ?string, industries: list<string>, collection_ids: list<int>}  $other
     */
    private function score(array $mine, array $other, int $categoryId): float
    {
        $score = 0.0;

        if (in_array($categoryId, $other['collection_ids'], true)) {
            $score += self::SCORES['category'];
        }

        if ($mine['safety_class'] !== null && $other['safety_class'] !== null
            && self::baseClass($mine['safety_class']) === self::baseClass($other['safety_class'])) {
            $score += self::SCORES['safety_class'];
        }

        $score += self::SCORES['features'] * self::overlap($mine['features'], $other['features']);
        $score += self::SCORES['standards'] * self::overlap($mine['standards'], $this->standardFamilies($other['standards']));
        $score += self::SCORES['industries'] * self::overlap($mine['industries'], $other['industries']);

        foreach (['toecap', 'cut'] as $attribute) {
            if ($mine[$attribute] !== null && strcasecmp($mine[$attribute], (string) $other[$attribute]) === 0 && strcasecmp($mine[$attribute], 'none') !== 0) {
                $score += self::SCORES[$attribute];
            }
        }

        if ($mine['gender'] !== null && $other['gender'] !== null) {
            if (strcasecmp($mine['gender'], $other['gender']) === 0) {
                $score += self::SCORES['gender'];
            } elseif (strcasecmp($mine['gender'], 'Unisex') === 0 || strcasecmp($other['gender'], 'Unisex') === 0) {
                $score += self::SCORES['gender'] / 2;
            }
        }

        return $score;
    }

    /**
     * What this product is compared on, read from its own attributes.
     *
     * @return array{brand: ?string, safety_class: ?string, standards: list<string>, features: list<string>, toecap: ?string, cut: ?string, gender: ?string, industries: list<string>}
     */
    private function traits(Product $product): array
    {
        return [
            'brand' => $this->text($product->brand?->name),
            'safety_class' => $this->text($product->attr('safety_class')),
            'standards' => $this->standardFamilies($this->list($product->attr('standards'))),
            'features' => $this->list($product->attr('features')),
            'toecap' => $this->text($product->attr('toecap')),
            'cut' => $this->text($product->attr('cut')),
            'gender' => $this->text($product->attr('gender')),
            'industries' => $this->list($product->attr('industries')),
        ];
    }

    /**
     * The product's standards as the index stores them, to find candidates.
     *
     * @return list<string>
     */
    private function standardValues(Product $product): array
    {
        return $this->list($product->attr('standards'));
    }

    /**
     * @param  list<string>  $standards
     * @return list<string>
     */
    private function standardFamilies(array $standards): array
    {
        return array_values(array_unique(array_map(self::family(...), $standards)));
    }

    /**
     * The standard without its year: EN ISO 20345:2011 and EN ISO 20345:2022 are the same family.
     */
    private static function family(string $standard): string
    {
        return strtoupper(trim((string) preg_replace('/:\s*\d{4}$/', '', $standard)));
    }

    /**
     * S3L and S3S (leather or synthetic upper) are S3 for the purpose of comparing.
     */
    private static function baseClass(string $class): string
    {
        return strtoupper((string) preg_replace('/(?<=\d)[LS]$/i', '', trim($class)));
    }

    /**
     * Every spelling of the same class the index may hold, to find candidates.
     *
     * @return list<string>
     */
    private static function classFamily(string $class): array
    {
        $base = self::baseClass($class);

        return [$base, $base.'L', $base.'S'];
    }

    /**
     * Dice coefficient of two lists, 0 to 1; 0 when either is empty.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private static function overlap(array $a, array $b): float
    {
        if ($a === [] || $b === []) {
            return 0.0;
        }

        $a = array_values(array_unique(array_map(strtoupper(...), $a)));
        $b = array_values(array_unique(array_map(strtoupper(...), $b)));

        return 2 * count(array_intersect($a, $b)) / (count($a) + count($b));
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return list<string>
     */
    private function list(mixed $value): array
    {
        return array_values(array_filter(
            array_map(fn (mixed $item): string => trim((string) $item), is_array($value) ? $value : []),
            fn (string $item): bool => $item !== '',
        ));
    }
}
