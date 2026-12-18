<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Seo;

use App\Support\MetaText;
use Lunar\Models\Product;

/**
 * A meta description built from a product's key points, for a product whose vendor gives no short description (Beeswift's
 * data file has none). It reads as the brand, the name and the first key points, cut at a word boundary, so it is a fallback:
 * hand-written copy is better and the command that uses this never replaces it. Null when the product has no key points.
 */
final class MetaDescriptionGenerator
{
    public const int LIMIT = 160;

    public function generate(Product $product): ?string
    {
        $points = $this->points($product);

        if ($points === []) {
            return null;
        }

        return MetaText::truncate($this->lead($product).implode('; ', $points).'.', self::LIMIT);
    }

    /**
     * @return list<string>
     */
    private function points(Product $product): array
    {
        $points = [];

        foreach ((array) $product->attr('key_points') as $point) {
            $point = trim((string) $point);

            // A point ending in a colon is a heading for the list under it ("Kit includes:"), not a feature.
            if ($point === '' || str_ends_with($point, ':')) {
                continue;
            }

            $point = rtrim($point, " \t\n\r\0\x0B.;,");

            if ($point !== '') {
                $points[] = $point;
            }
        }

        return $points;
    }

    private function lead(Product $product): string
    {
        $name = trim((string) $product->translateAttribute('name'));
        $brand = $product->brand?->name;

        if ($brand !== null && ! str_contains(mb_strtolower($name), mb_strtolower($brand))) {
            $name = "{$brand} {$name}";
        }

        return "{$name}: ";
    }
}
