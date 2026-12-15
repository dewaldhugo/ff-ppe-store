<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Collections;

/**
 * The collections the data contract names (docs/data-contract.md,
 * Collections): the customer-facing category tree and the `clearance` range.
 *
 * The one definition. The foundation seeder creates what is missing from it,
 * and `catalogue:restructure-categories` moves a database that was seeded
 * with an earlier tree into this shape. Order here is the menu order.
 */
final class CategoryTree
{
    public const string CATEGORIES = 'categories';

    public const string RANGES = 'ranges';

    /** Collection group handle => [group name, tree of handle => [name, children]]. */
    public const array GROUPS = [
        self::CATEGORIES => ['Categories', [
            'safety-footwear' => ['Safety Footwear', [
                'safety-boots' => ['Safety Boots', []],
                'safety-shoes' => ['Safety Shoes', []],
                'safety-trainers' => ['Safety Trainers', []],
                'safety-wellingtons' => ['Safety Wellingtons', []],
                'occupational-footwear' => ['Occupational Footwear', []],
                'metal-free-metatarsal' => ['Metal-Free & Metatarsal', []],
                'tactical-footwear' => ['Tactical & Emergency Services Footwear', []],
                'hygiene-footwear' => ['Hygiene Footwear', []],
            ]],
            'non-safety-footwear' => ['Non-Safety Footwear', [
                'casual-footwear' => ['Casual, Formal & Work Shoes', []],
                'boots' => ['Boots', []],
                'sports-trainers' => ['Sports & Trainers', []],
                'hiking-outdoor' => ['Hiking & Outdoor', []],
                'wellingtons' => ['Wellingtons & Waders', []],
            ]],
            'apparel' => ['Apparel', [
                'jackets-fleeces' => ['Jackets, Body Warmers & Fleeces', []],
                'trousers-shorts' => ['Trousers & Shorts', []],
                'tshirts-polos-shirts' => ['T-shirts, Polos & Shirts', []],
                'sweatshirts-hoodies' => ['Sweatshirts & Hoodies', []],
                'activewear-loungewear' => ['Activewear & Loungewear', []],
                'base-layers' => ['Base Layers', []],
                'coveralls' => ['Coveralls', []],
                'high-visibility' => ['High Visibility', []],
                'waterproof-weather-protection' => ['Waterproof & Weather Protection', []],
                'flame-retardant-arc-flash' => ['Flame Retardant & ARC Flash', []],
            ]],
            'ppe-gear' => ['PPE & Gear', [
                'gloves' => ['Gloves', []],
                'eye-face-protection' => ['Eye & Face Protection', []],
                'fall-protection' => ['Fall Protection', []],
                'overshoes' => ['Overshoes', []],
                'hard-hats-helmets' => ['Hard Hats & Helmets', []],
                'hearing-protection' => ['Hearing Protection', []],
                'respiratory-protection' => ['Respiratory Protection', []],
                'first-aid-medical' => ['First Aid & Medical', []],
                'knives-cutting-tools' => ['Knives & Cutting Tools', []],
                'safety-signs' => ['Safety Signs', []],
                'hygiene-skin-care-spill-control' => ['Hygiene, Skin Care & Spill Control', []],
                'knee-protection' => ['Knee Pads & Kneeling Protection', []],
                'other-ppe' => ['Other PPE', []],
            ]],
            'accessories' => ['Accessories', [
                'socks' => ['Socks', []],
                'hats-beanies-scarves' => ['Hats, Beanies & Scarves', []],
                'insoles-laces-shoe-care' => ['Insoles, Laces & Shoe Care', []],
                'bags-wallets' => ['Bags & Wallets', []],
                'sunglasses' => ['Sunglasses', []],
                'other-accessories' => ['Other Accessories', []],
            ]],
        ]],
        self::RANGES => ['Ranges', [
            'clearance' => ['Clearance', []],
        ]],
    ];

    /**
     * Handles whose contract name changed: handle => the name it was seeded
     * with before. A collection still carrying that old name is renamed by
     * the restructure command; a name edited in the admin panel is left alone.
     */
    public const array RENAMED_FROM = [
        'wellingtons' => 'Wellingtons',
        'casual-footwear' => 'Casual Footwear',
    ];

    /**
     * Categories the contract no longer has. A database seeded before they were dropped still holds
     * them, and `catalogue:restructure-categories` deletes them: it detaches their products, drafts
     * those left in no category and removes the registry row. The seeder never recreates them.
     *
     * @var list<string>
     */
    public const array RETIRED = [
        'slippers',
        'plimsolls',
        'sandals-summer-shoes',
    ];

    /**
     * Every handle in the categories group with its parent handle (null for a
     * top-level category), in menu order.
     *
     * @return array<string, ?string>
     */
    public static function parents(): array
    {
        $parents = [];

        foreach (self::GROUPS[self::CATEGORIES][1] as $handle => [, $children]) {
            $parents[$handle] = null;

            foreach (array_keys($children) as $child) {
                $parents[$child] = $handle;
            }
        }

        return $parents;
    }

    /**
     * The handles of the leaf categories: the only ones a product is put in.
     *
     * @return list<string>
     */
    public static function leaves(): array
    {
        return array_keys(array_filter(self::parents(), fn (?string $parent): bool => $parent !== null));
    }

    /** The two top-level categories whose products are sized in UK shoe sizes. */
    public const array FOOTWEAR_TOPS = ['safety-footwear', 'non-safety-footwear'];

    /**
     * The leaf categories under a handle: the handle itself when it is a leaf, otherwise every leaf below it, at any depth. A
     * product belongs to a leaf only (never to a top level), so this is what a "top level" category means for products.
     * An unknown handle gives an empty list.
     *
     * @return list<string>
     */
    public static function leavesUnder(string $handle): array
    {
        $find = function (array $tree) use (&$find, $handle): ?array {
            foreach ($tree as $key => [, $children]) {
                if ($key === $handle) {
                    return [$key => [null, $children]];
                }

                if (($found = $find($children)) !== null) {
                    return $found;
                }
            }

            return null;
        };

        $node = $find(self::GROUPS[self::CATEGORIES][1]);

        if ($node === null) {
            return [];
        }

        $collect = function (string $key, array $children) use (&$collect): array {
            if ($children === []) {
                return [$key];
            }

            $leaves = [];

            foreach ($children as $childKey => [, $grandChildren]) {
                array_push($leaves, ...$collect($childKey, $grandChildren));
            }

            return $leaves;
        };

        return $collect($handle, $node[$handle][1]);
    }

    public static function isFootwear(string $leafHandle): bool
    {
        return in_array(self::parents()[$leafHandle] ?? null, self::FOOTWEAR_TOPS, true);
    }

    /**
     * Contract product type handle for a leaf. Every footwear leaf is
     * `safety-footwear`; every other leaf is listed here.
     */
    public const array LEAF_PRODUCT_TYPE = [
        'jackets-fleeces' => 'workwear',
        'trousers-shorts' => 'workwear',
        'tshirts-polos-shirts' => 'workwear',
        'sweatshirts-hoodies' => 'workwear',
        'activewear-loungewear' => 'workwear',
        'base-layers' => 'workwear',
        'coveralls' => 'workwear',
        'high-visibility' => 'workwear',
        'waterproof-weather-protection' => 'workwear',
        'flame-retardant-arc-flash' => 'workwear',
        'gloves' => 'gloves',
        'eye-face-protection' => 'head-protection',
        'hard-hats-helmets' => 'head-protection',
        'hearing-protection' => 'head-protection',
        'respiratory-protection' => 'head-protection',
        'fall-protection' => 'ppe',
        'overshoes' => 'ppe',
        'first-aid-medical' => 'ppe',
        'knives-cutting-tools' => 'ppe',
        'safety-signs' => 'ppe',
        'hygiene-skin-care-spill-control' => 'ppe',
        'knee-protection' => 'ppe',
        'other-ppe' => 'ppe',
        'socks' => 'accessories',
        'hats-beanies-scarves' => 'accessories',
        'insoles-laces-shoe-care' => 'accessories',
        'bags-wallets' => 'accessories',
        'sunglasses' => 'accessories',
        'other-accessories' => 'accessories',
    ];

    public static function productType(string $leafHandle): string
    {
        return self::isFootwear($leafHandle) ? 'safety-footwear' : (self::LEAF_PRODUCT_TYPE[$leafHandle] ?? 'accessories');
    }
}
