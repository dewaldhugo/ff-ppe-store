<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use Illuminate\Support\Str;

/**
 * The addresses of brands removed for good (`catalogue:remove-brands`), which answer 410 Gone instead of 404 so search
 * engines drop them sooner. A product slug is Str::slug(brand . ' ' . name) (GenerateProductSlug), so everything a
 * removed brand sold starts with the brand's slug and a hyphen: `all-saints-` covers /products/all-saints-anything.
 * The lists are in `config/seo.php` (`gone`). A product page only answers 410 when no product has that slug, so a
 * product that still exists is never hidden by a prefix.
 */
final class GoneUrls
{
    public function product(string $slug): bool
    {
        $slug = Str::lower($slug);

        foreach ((array) config('seo.gone.product_prefixes', []) as $prefix) {
            if ($prefix !== '' && str_starts_with($slug, Str::lower((string) $prefix))) {
                return true;
            }
        }

        return false;
    }

    public function brand(string $slug): bool
    {
        return in_array(Str::lower($slug), array_map('strtolower', (array) config('seo.gone.brand_slugs', [])), true);
    }
}
