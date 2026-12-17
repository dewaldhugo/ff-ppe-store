<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Support\PlainText;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

/**
 * A hash of what a searcher sees on a product page, and nothing else: name, description, brand, every price,
 * whether each variant can be bought, the picture file names in display order and the set of variant options
 * (colours and sizes). Everything is normalised first (tags and entities out, runs of whitespace collapsed, lists
 * sorted where their order carries no meaning), so a re-import that writes the same content in a different shape,
 * or touches `updated_at` and the stock count, does not change the hash.
 *
 * Stock counts are deliberately out: the page says "In stock" or "Out of stock", so only that flips the hash.
 *
 * The product must be loaded with `brand`, `variants.prices`, `variants.values.option` and `media`
 * (see self::RELATIONS) or each call will query for them.
 */
final class ContentFingerprint
{
    /** The relations forProduct() reads, to eager load for a chunk. */
    public const array RELATIONS = ['brand', 'variants.prices', 'variants.values.option', 'media'];

    public function forProduct(Product $product): string
    {
        $variants = [];
        $options = [];

        foreach ($product->variants as $variant) {
            $variants[] = $this->variant($variant);

            foreach ($variant->values as $value) {
                $options[] = self::text($value->option?->translate('name')).'='.self::text($value->translate('name'));
            }
        }

        sort($variants);
        $options = array_values(array_unique($options));
        sort($options);

        $images = $product->getMedia((string) config('lunar.media.collection'))
            ->map(fn ($media): string => (string) $media->file_name)
            ->values()
            ->all();

        return hash('sha256', json_encode([
            'name' => self::text($product->translateAttribute('name')),
            'description' => self::text(PlainText::from($product->translateAttribute('description'))),
            'brand' => self::text($product->brand?->name),
            'published' => $product->status === 'published',
            'variants' => $variants,
            'options' => $options,
            'images' => $images,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Availability and prices of one variant as a line of text, so variants can be sorted whatever order they load in.
     */
    private function variant(ProductVariant $variant): string
    {
        $prices = [];

        foreach ($variant->prices as $price) {
            $prices[] = implode(':', [
                (int) $price->currency_id,
                (int) $price->customer_group_id,
                (int) $price->min_quantity,
                (int) $price->getRawOriginal('price'),
                (int) $price->getRawOriginal('compare_price'),
            ]);
        }

        sort($prices);

        $available = $variant->stock > 0 || $variant->purchasable === 'always';

        return ($available ? 'in' : 'out').'|'.implode(',', $prices);
    }

    /**
     * Trimmed, with every run of whitespace (including line breaks) as one space.
     */
    public static function text(mixed $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $value));
    }
}
