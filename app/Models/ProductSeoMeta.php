<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Lunar\Models\Product;

/**
 * The storefront's own meta title and description for a product (App\Domain\Catalogue\Seo\ProductMetaTags reads
 * it, App\Domain\Catalogue\Seo\ProductSeoMetaSync creates it). One row per product, created once and never
 * regenerated after that.
 *
 * @property int $id
 * @property int $product_id
 * @property string $generated_title
 * @property ?string $generated_description
 * @property ?string $meta_title Staff override. Null uses the generated title.
 * @property ?string $meta_description Staff override. Null uses the generated description.
 * @property bool $needs_review
 * @property ?string $review_reason
 */
final class ProductSeoMeta extends Model
{
    protected $table = 'product_seo_meta';

    protected $fillable = ['product_id', 'generated_title', 'generated_description', 'meta_title', 'meta_description', 'needs_review', 'review_reason'];

    protected function casts(): array
    {
        return ['needs_review' => 'boolean'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
