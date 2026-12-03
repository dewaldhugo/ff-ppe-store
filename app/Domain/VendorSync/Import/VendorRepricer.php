<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Import;

use App\Domain\VendorSync\Models\VendorMarkup;
use App\Domain\VendorSync\Normalisers\Money;
use App\Domain\VendorSync\Normalisers\PricingRules;
use Illuminate\Support\Facades\DB;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Product;
use Lunar\Models\ProductVariant;

/**
 * Reprices a vendor's catalogue from the cost already stored, at the vendor's current markup (Vendor markups in the admin). It
 * changes the listing price of the vendor's variants and nothing else: no vendor is contacted, orders and invoices keep the price
 * they were placed at, and client prices agreed for one customer are not touched. It does the same sum the importer does
 * (cost x markup, rounded half up to the penny), so the next catalogue run finds the prices where it would have put them.
 *
 * Skipped: a variant with no cost or no GBP price (unpriced, or held for review), and a variant supplied by more than one vendor (whose
 * price is not this vendor's alone). A compare price that the new price reaches or passes is cleared, as the importer does; one the
 * price has dropped away from is not restored (the RRP is not stored), the next catalogue run does that.
 *
 * The products whose price changed are reindexed in one batch afterwards (docs/search.md).
 */
final class VendorRepricer
{
    private const int CHUNK = 500;

    /**
     * @return array{vendor: string, markup: string, variants: int, changed: int, unchanged: int, products: int}
     */
    public function run(string $vendorCode, bool $dryRun = false): array
    {
        $code = strtoupper($vendorCode);
        $markup = PricingRules::markup($code);
        $group = CustomerGroup::query()->where('handle', 'retail')->sole();
        $currency = Currency::getDefault();

        $variants = 0;
        $changed = 0;
        $products = [];

        DB::table('vendor_offers as o')
            ->join('vendors as v', 'v.id', '=', 'o.vendor_id')
            ->join('lunar_prices as p', function ($join) use ($group, $currency): void {
                $join->on('p.priceable_id', '=', 'o.product_variant_id')
                    ->where('p.priceable_type', (new ProductVariant)->getMorphClass())
                    ->where('p.customer_group_id', $group->id)
                    ->where('p.currency_id', $currency->id)
                    ->where('p.min_quantity', 1);
            })
            ->join('lunar_product_variants as pv', 'pv.id', '=', 'o.product_variant_id')
            ->where('v.code', $code)
            ->where('o.cost_price', '>', 0)
            ->whereNotExists(fn ($query) => $query->from('vendor_offers as other')
                ->whereColumn('other.product_variant_id', 'o.product_variant_id')
                ->whereColumn('other.id', '<>', 'o.id'))
            ->select(['p.id as price_id', 'o.cost_price', 'p.price', 'p.compare_price', 'pv.product_id'])
            ->chunkById(self::CHUNK, function ($rows) use ($markup, $dryRun, &$variants, &$changed, &$products): void {
                foreach ($rows as $row) {
                    $variants++;
                    $new = Money::multiply((int) $row->cost_price, $markup);
                    $compare = $row->compare_price !== null && (int) $row->compare_price > $new ? (int) $row->compare_price : null;

                    if ((int) $row->price === $new && ($row->compare_price === null ? null : (int) $row->compare_price) === $compare) {
                        continue;
                    }

                    $changed++;
                    $products[(int) $row->product_id] = true;

                    if (! $dryRun) {
                        DB::table('lunar_prices')->where('id', $row->price_id)->update(['price' => $new, 'compare_price' => $compare, 'updated_at' => now()]);
                    }
                }
            }, 'p.id', 'price_id');

        if (! $dryRun) {
            foreach (array_chunk(array_keys($products), 200) as $ids) {
                Product::query()->whereIn('id', $ids)->get()->searchable();
            }

            // Remember what the listing prices now stand at, so the admin can tell when the setting is ahead of them.
            VendorMarkup::query()->where('vendor_code', $code)->get()->each->update(['applied_markup' => $markup, 'applied_at' => now()]);
        }

        return [
            'vendor' => $code,
            'markup' => $markup,
            'variants' => $variants,
            'changed' => $changed,
            'unchanged' => $variants - $changed,
            'products' => count($products),
        ];
    }
}
