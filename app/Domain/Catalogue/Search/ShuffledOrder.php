<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Search;

/**
 * A random order of product IDs that stays the same for one seed. The listing picks a new seed each time a visitor
 * opens it, so every visit starts with a different mix and no brand always sits first; paging and filtering within
 * the visit keep the same seed, so page 2 carries on from page 1 and a filter does not jump the products around.
 *
 * Each product's place depends only on the seed and its own ID, never on which other products are in the list, so
 * the products left after a filter keep the order they had before it.
 */
final class ShuffledOrder
{
    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    public static function sort(array $ids, int $seed): array
    {
        $keys = [];

        foreach ($ids as $id) {
            $keys[$id] = crc32($seed.':'.$id);
        }

        uksort($keys, fn (int $a, int $b): int => [$keys[$a], $a] <=> [$keys[$b], $b]);

        return array_keys($keys);
    }
}
