<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Seo;

use App\Models\ProductSeoMeta;
use App\Support\MetaText;
use App\Support\PlainText;
use Lunar\Models\Product;

/**
 * A product's meta title and description: a staff override from product_seo_meta when there is one, otherwise
 * generated from the product's own brand, name, title and short description. App\Domain\Catalogue\Seo\ProductSeoMetaSync
 * writes the row a new product gets (generated once, never overwritten); this class is the one place both sides
 * generate from, so the row and a live page always agree.
 */
final class ProductMetaTags
{
    private const MIN_TITLE_LENGTH = 15;

    private const MAX_TITLE_LENGTH = 70;

    private const MAX_DESCRIPTION_LENGTH = 160;

    /**
     * The title and description to show for the product: its override where one is set, the generated
     * version otherwise.
     *
     * @return array{title: string, description: ?string}
     */
    public function resolve(Product $product): array
    {
        $meta = $this->overrideFor($product);

        $title = $meta?->meta_title;
        $description = $meta?->meta_description;

        return [
            'title' => $title !== null && $title !== '' ? $title : $this->generateTitle($product),
            'description' => $description !== null && $description !== '' ? $description : $this->generateDescription($product),
        ];
    }

    public function generateTitle(Product $product): string
    {
        return MetaText::truncate($this->rawTitle($product), self::MAX_TITLE_LENGTH);
    }

    public function generateDescription(Product $product): ?string
    {
        $description = PlainText::from($product->translateAttribute('short_description'));

        return $description === '' ? null : MetaText::truncate($description, self::MAX_DESCRIPTION_LENGTH);
    }

    /**
     * Whether a freshly generated title/description is good enough to leave as-is, or should be flagged
     * for a human to write an override: a title that had to be cut for length, one too short to be a bare
     * brand name and little else, or no short description to draw a description from.
     *
     * @return array{needsReview: bool, reason: ?string}
     */
    public function evaluate(Product $product, string $title, ?string $description): array
    {
        if (mb_strlen($this->rawTitle($product)) > self::MAX_TITLE_LENGTH) {
            return ['needsReview' => true, 'reason' => 'title_too_long'];
        }

        if (mb_strlen(trim($title)) < self::MIN_TITLE_LENGTH) {
            return ['needsReview' => true, 'reason' => 'title_too_short'];
        }

        if ($description === null) {
            return ['needsReview' => true, 'reason' => 'no_description'];
        }

        return ['needsReview' => false, 'reason' => null];
    }

    private function rawTitle(Product $product): string
    {
        $name = (string) $product->translateAttribute('name');
        $title = (string) $product->translateAttribute('title');

        $parts = [
            $product->brand?->name,
            $title !== '' && str_contains(mb_strtolower($title), mb_strtolower($name)) ? $title : trim($name.' '.$title),
        ];

        return implode(' ', array_filter($parts));
    }

    private function overrideFor(Product $product): ?ProductSeoMeta
    {
        return ProductSeoMeta::query()->where('product_id', $product->id)->first();
    }
}
