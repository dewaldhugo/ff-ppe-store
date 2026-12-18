<?php

declare(strict_types=1);

namespace App\Domain\Catalogue\Brands;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Lunar\Models\Brand;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Removes brands for good, with every product they own and everything that hangs off those products: variants, prices, URLs, pictures
 * and their files, collection and customer group links, associations, carts lines, favourites, the search entries, the storefront brand
 * record and the import records (`vendor_products`, `vendor_offers`, `vendor_field_locks`, `vendor_raw_records`).
 *
 * This is a deliberate exception to "the storefront never writes the vendor tables": the import records of a removed product point at a
 * product that no longer exists, so they go with it. The vendor must also be told to skip the brand (`excluded_brands` in
 * config/vendorsync.php), or the next import creates the brand again.
 *
 * Orders are history: the removal is refused while an order line points at one of the products.
 */
final class BrandRemover
{
    private const int CHUNK = 500;

    /**
     * What removing the named brands would delete. Nothing is changed.
     *
     * @param  list<string>  $names  Brand names, matched case-insensitively and in full.
     * @return array{brands: list<array{id: int, name: string, products: int, published: int, variants: int}>, missing: list<string>, product_ids: list<int>, variant_ids: list<int>, order_lines: int, counts: array<string, int>}
     */
    public function plan(array $names): array
    {
        $brands = [];
        $missing = [];
        $productIds = [];
        $variantIds = [];

        foreach ($names as $name) {
            $found = Brand::query()->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->get();

            if ($found->isEmpty()) {
                $missing[] = $name;

                continue;
            }

            foreach ($found as $brand) {
                $products = Product::withTrashed()->where('brand_id', $brand->id)->get(['id', 'status', 'deleted_at']);
                $variants = ProductVariant::withTrashed()->whereIn('product_id', $products->pluck('id'))->pluck('id');

                $brands[] = [
                    'id' => $brand->id,
                    'name' => $brand->name,
                    'products' => $products->count(),
                    'published' => $products->where('status', 'published')->whereNull('deleted_at')->count(),
                    'variants' => $variants->count(),
                ];

                $productIds = [...$productIds, ...$products->pluck('id')->all()];
                $variantIds = [...$variantIds, ...$variants->all()];
            }
        }

        $productMorph = (new Product)->getMorphClass();
        $variantMorph = (new ProductVariant)->getMorphClass();

        $counts = [
            'vendor_products' => $this->countIn('vendor_products', 'product_id', $productIds),
            'vendor_offers' => $this->countIn('vendor_offers', 'product_variant_id', $variantIds),
            'vendor_field_locks' => $this->countIn('vendor_field_locks', 'product_id', $productIds),
            'prices' => $this->countIn('lunar_prices', 'priceable_id', $variantIds, ['priceable_type' => $variantMorph]),
            'urls' => $this->countIn('lunar_urls', 'element_id', $productIds, ['element_type' => $productMorph]),
            'pictures_and_files' => $this->countIn('media', 'model_id', $productIds, ['model_type' => $productMorph])
                + $this->countIn('media', 'model_id', $variantIds, ['model_type' => $variantMorph]),
            'collection_links' => $this->countIn('lunar_collection_product', 'product_id', $productIds),
            'cart_lines' => $this->countIn('lunar_cart_lines', 'purchasable_id', $variantIds, ['purchasable_type' => $variantMorph]),
            'favourites' => $this->countIn('favourites', 'product_id', $productIds),
        ];

        return [
            'brands' => $brands,
            'missing' => $missing,
            'product_ids' => $productIds,
            'variant_ids' => $variantIds,
            'order_lines' => $this->countIn('lunar_order_lines', 'purchasable_id', $variantIds, ['purchasable_type' => $variantMorph]),
            'counts' => $counts,
        ];
    }

    /**
     * Delete what plan() described.
     *
     * @param  array{brands: list<array{id: int, name: string, products: int, published: int, variants: int}>, missing: list<string>, product_ids: list<int>, variant_ids: list<int>, order_lines: int, counts: array<string, int>}  $plan
     */
    public function remove(array $plan): void
    {
        if ($plan['order_lines'] > 0) {
            throw new RuntimeException("{$plan['order_lines']} order line(s) point at these products. Orders are kept as history, so nothing was removed.");
        }

        $productIds = $plan['product_ids'];
        $variantIds = $plan['variant_ids'];
        $brandIds = array_column($plan['brands'], 'id');

        // Out of the search index first: a delete done in SQL never reaches Scout.
        foreach (array_chunk($productIds, self::CHUNK) as $chunk) {
            Product::withTrashed()->whereIn('id', $chunk)->get()->unsearchable();
        }

        $productMorph = (new Product)->getMorphClass();
        $variantMorph = (new ProductVariant)->getMorphClass();
        $brandMorph = (new Brand)->getMorphClass();

        DB::transaction(function () use ($productIds, $variantIds, $brandIds, $productMorph, $variantMorph): void {
            // The vendor's records of these products, which would otherwise be left pointing at nothing.
            foreach ($this->vendorKeys($productIds) as $vendorId => $external) {
                foreach (array_chunk($external, self::CHUNK) as $chunk) {
                    DB::table('vendor_raw_records')->where('vendor_id', $vendorId)->whereIn('external_id', $chunk)->delete();
                }
            }

            $this->deleteIn('vendor_offers', 'product_variant_id', $variantIds);
            $this->deleteIn('vendor_field_locks', 'product_id', $productIds);
            $this->deleteIn('vendor_products', 'product_id', $productIds);

            $this->deleteIn('lunar_cart_lines', 'purchasable_id', $variantIds, ['purchasable_type' => $variantMorph]);
            $this->deleteIn('lunar_prices', 'priceable_id', $variantIds, ['priceable_type' => $variantMorph]);
            $this->deleteIn('lunar_product_option_value_product_variant', 'variant_id', $variantIds);
            $this->deleteIn('lunar_media_product_variant', 'product_variant_id', $variantIds);
            $this->deleteIn('lunar_product_variants', 'id', $variantIds);

            foreach (['lunar_collection_product', 'lunar_customer_group_product', 'lunar_product_product_option'] as $pivot) {
                $this->deleteIn($pivot, 'product_id', $productIds);
            }

            $this->deleteIn('lunar_product_associations', 'product_parent_id', $productIds);
            $this->deleteIn('lunar_product_associations', 'product_target_id', $productIds);
            $this->deleteIn('lunar_urls', 'element_id', $productIds, ['element_type' => $productMorph]);

            foreach (['lunar_channelables' => 'channelable', 'lunar_taggables' => 'taggable', 'seo_fingerprints' => 'fingerprintable'] as $table => $morph) {
                $this->deleteIn($table, $morph.'_id', $productIds, [$morph.'_type' => $productMorph]);
            }

            $this->deleteIn('lunar_discount_purchasables', 'purchasable_id', $productIds, ['purchasable_type' => $productMorph]);

            // Favourites, client prices, video links and spotlight banners go with the product (foreign keys with cascade).
            $this->deleteIn('lunar_products', 'id', $productIds);

            // The storefront brand records, once nothing else belongs to them; then the Lunar brands.
            $storefrontIds = DB::table('storefront_brand_members')->whereIn('brand_id', $brandIds)->pluck('storefront_brand_id')->all();
            $this->deleteIn('lunar_brand_collection', 'brand_id', $brandIds);
            $this->deleteIn('lunar_brands', 'id', $brandIds);

            $orphaned = DB::table('storefront_brands')->whereIn('id', $storefrontIds)
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('storefront_brand_members')->whereColumn('storefront_brand_members.storefront_brand_id', 'storefront_brands.id'))
                ->pluck('id')->all();
            $this->deleteIn('storefront_brands', 'id', $orphaned);
        });

        // The pictures last, after the commit: a file that is deleted cannot come back if the transaction had rolled back.
        foreach ([[$productMorph, $productIds], [$variantMorph, $variantIds], [$brandMorph, $brandIds]] as [$morph, $ids]) {
            foreach (array_chunk($ids, self::CHUNK) as $chunk) {
                Media::query()->where('model_type', $morph)->whereIn('model_id', $chunk)->get()->each->delete();
            }
        }
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, list<string>> The vendor's product identifiers by vendor id.
     */
    private function vendorKeys(array $ids): array
    {
        $keys = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (DB::table('vendor_products')->whereIn('product_id', $chunk)->get(['vendor_id', 'vendor_product_id']) as $row) {
                $keys[(int) $row->vendor_id][] = (string) $row->vendor_product_id;
            }
        }

        return $keys;
    }

    /**
     * @param  list<int>  $ids
     * @param  array<string, string>  $where
     */
    private function countIn(string $table, string $column, array $ids, array $where = []): int
    {
        if ($ids === [] || ! Schema::hasTable($table)) {
            return 0;
        }

        $total = 0;

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $total += DB::table($table)->where($where)->whereIn($column, $chunk)->count();
        }

        return $total;
    }

    /**
     * @param  list<int>  $ids
     * @param  array<string, string>  $where
     */
    private function deleteIn(string $table, string $column, array $ids, array $where = []): void
    {
        if ($ids === [] || ! Schema::hasTable($table)) {
            return;
        }

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            DB::table($table)->where($where)->whereIn($column, $chunk)->delete();
        }
    }
}
