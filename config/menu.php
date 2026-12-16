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
     * with the most products (the same as the home page strip), shown as logos; links are route names that exist.
     */
    'panel' => [
        'standards_title' => 'Shop by standard',
        'brands_title' => 'Popular brands',
        'brands_limit' => 6,
        'links' => [
            ['route' => 'brands', 'label' => 'All brands'],
            ['route' => 'wear-trials', 'label' => 'Free wear trials'],
        ],
    ],

];
