<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Catalogue\Keys\CatalogueKeys;
use App\Domain\Catalogue\Keys\KeyType;
use Lunar\Models\Collection;

/**
 * The search title and meta description of a category or brand page, written around the terms business buyers search
 * for ("safety boots UK", "metal free safety boots"). The words live in `config/seo.php` (`listing_meta`, keyed by the
 * collection's contract handle), so they can be edited without touching code. A category with no entry, and every
 * filtered, searched or paged listing, keeps the plain heading and generic description from CategoryListing.
 */
final class ListingMeta
{
    private const string TRADE = 'Trade pricing, bulk orders and fast nationwide dispatch for UK businesses.';

    /**
     * @return array{title: string, description: string}|null
     */
    public function forCategory(Collection $collection): ?array
    {
        $handle = CatalogueKeys::handleFor(KeyType::Collection, $collection);

        /** @var array{0: string, 1: string}|null $entry */
        $entry = $handle === null ? null : config('seo.listing_meta.'.$handle);

        if (! is_array($entry)) {
            return null;
        }

        return ['title' => $entry[0], 'description' => $entry[1].' '.self::TRADE];
    }

    /**
     * @return array{title: string, description: string}
     */
    public function forBrand(string $name): array
    {
        return [
            'title' => $name.' PPE & Workwear Supplier UK',
            'description' => 'Shop the '.$name.' range at Frontline Safety Gear, a UK trade supplier of safety footwear, workwear and PPE. '.self::TRADE,
        ];
    }
}
