<?php

declare(strict_types=1);

/*
 * The Products menu in the header (resources/views/components/storefront/header.blade.php, App\Domain\Catalogue\Menu).
 * The categories themselves come from the admin panel; this file only shapes how the menu shows them.
 */
return [

    /*
     * How many sub-categories a column lists. A column with more shows the ones with the most published products (in the
     * order set in the admin panel) and ends with a "View all" link to its category. While the search index cannot be
     * reached, the first ones in the admin panel's order are shown instead. A sub-category with no published product is
     * left out of the menu (its page and the footer still list it).
     */
    'limit' => 8,

    /*
     * A shorter name for the menu where the real one wraps onto two lines: category handle => name. The category keeps its
     * own name everywhere else.
     */
    'labels' => [
        'tactical-footwear' => 'Tactical & Emergency',
    ],

    /*
     * The panel under the columns. The standards are the chips of config/homepage.php (standards); the brands are the ones
     * named in `brands` (slugs, in this order, each linking to its /brands page), shown as logos, followed by a
     * "View all N brands" link to /brands; links are route names that exist.
     */
    'panel' => [
        'standards_title' => 'Shop by standard',
        'brands_title' => 'Popular brands',
        'brands' => ['safety-jogger', 'stanley', 'portwest', 'beeswift', 'blackrock'],

        /*
         * Brands shown as a coloured tile instead of a plain logo: brand slug => the tile's background (six hex digits) and
         * its logo, a transparent picture made for that background (public/images). The tile is the same size as every other
         * brand's place in the row. A brand not listed here shows its own logo as it is.
         */
        'brand_tiles' => [
            'safety-jogger' => ['background' => '2D2926', 'logo' => 'images/brands/trimmed/safety-jogger.png'],
            'stanley' => ['background' => 'FBD504', 'logo' => 'images/brands/menu/stanley.png'],
            'beeswift' => ['background' => '191E22', 'logo' => 'images/brands/menu/beeswift.png'],
            'blackrock' => ['background' => '2D2A26', 'logo' => 'images/brands/menu/blackrock.png'],
            // Portwest's own navy and orange mark on a light grey tile.
            'portwest' => ['background' => 'E5E7EB', 'logo' => 'images/brands/menu/portwest.png'],
        ],
        'links' => [
            ['route' => 'wear-trials', 'label' => 'Free wear trials'],
        ],
    ],

];
