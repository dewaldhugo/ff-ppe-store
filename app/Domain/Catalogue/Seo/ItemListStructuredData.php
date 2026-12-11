<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Seo;

use Lunar\Models\Product;

/**
 * schema.org ItemList markup for a category, brand or search listing page:
 * the products shown, in order, each a ListItem with its own url and name.
 * No price is stated here (ProductStructuredData already carries the price,
 * guest-gated, on the product's own page); this is only an index of what is
 * on the page. position accounts for the offset of a page beyond the first.
 */
final class ItemListStructuredData
{
    /**
     * @param  list<Product>  $products  with brand and defaultUrl loaded
     */
    public function build(array $products, string $canonicalUrl, int $offset = 0): array
    {
        $items = [];

        foreach ($products as $index => $product) {
            if ($product->defaultUrl === null) {
                continue;
            }

            $items[] = [
                '@type' => 'ListItem',
                'position' => $offset + $index + 1,
                'url' => route('product', $product->defaultUrl->slug),
                'name' => trim(($product->brand?->name ?? '').' '.$product->translateAttribute('name')),
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'url' => $canonicalUrl,
            'itemListElement' => $items,
        ];
    }

    /**
     * @param  list<Product>  $products
     */
    public function toJson(array $products, string $canonicalUrl, int $offset = 0): string
    {
        return json_encode(
            $this->build($products, $canonicalUrl, $offset),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP,
        );
    }
}
