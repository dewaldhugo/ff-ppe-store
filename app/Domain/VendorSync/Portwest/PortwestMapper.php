<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Portwest;

use App\Domain\Catalogue\Collections\CategoryTree;
use App\Domain\Catalogue\Options\GarmentSizes;
use App\Domain\Catalogue\Options\ShoeSizes;
use App\Domain\VendorSync\Contracts\VendorMapper;
use App\Domain\VendorSync\Data\MappingResult;
use App\Domain\VendorSync\Data\NormalisedImage;
use App\Domain\VendorSync\Data\NormalisedProduct;
use App\Domain\VendorSync\Data\NormalisedVariant;
use App\Domain\VendorSync\Data\RawRecord;
use App\Domain\VendorSync\Import\DraftReason;
use App\Domain\VendorSync\Normalisers\Features;
use App\Domain\VendorSync\Normalisers\Money;
use App\Domain\VendorSync\Normalisers\PriceCalculator;
use App\Domain\VendorSync\Normalisers\SafetyClass;
use App\Domain\VendorSync\Support\SkuIssues;

/**
 * Maps one Portwest style of the one-off import to a normalised product (docs/vendorsync.md, Portwest).
 *
 * Two sources meet here. The client's table (`vendorsync.portwest.products`) gives the style, the colours to sell, the
 * distributor price (cost, ex VAT) and the category. The saved portwest.com page of each colour (`PortwestPage`) gives the name,
 * description, features, standards, materials, size range and pictures. The page has no per-size rows and no barcodes, so the
 * sizes come from its range (`PortwestSizes`) and no variant has an EAN. Portwest publishes no stock figure either: each variant
 * gets a stable pseudo-random quantity between `stock_min` and `stock_max`, a stated placeholder like Stanley's.
 */
final readonly class PortwestMapper implements VendorMapper
{
    public const string VENDOR_CODE = 'PW';

    /** Most key points a product carries (data-contract.md, Product attributes). */
    private const int KEY_POINTS = 10;

    /** A trouser's waist and leg are one choice (`30 Short`), sorted by waist and then by leg, as for Blackrock. */
    private const array FIT_ORDER = ['Short' => 0.1, 'Regular' => 0.2, 'Tall' => 0.3, 'X-Tall' => 0.4, 'Extra Tall' => 0.4];

    /**
     * @param  array<string, mixed>  $config  The `vendorsync.portwest` config.
     * @param  array<string, string>  $sizeChart  EU footwear size => UK size, Portwest's own chart.
     */
    public function __construct(
        private array $config,
        private Features $features,
        private PriceCalculator $prices,
        private array $sizeChart,
    ) {}

    public function map(RawRecord $record): MappingResult
    {
        /** @var array<string, mixed> $item */
        $item = $record->payload['item'] ?? [];
        /** @var array<string, array<string, mixed>|null> $pages */
        $pages = $record->payload['pages'] ?? [];

        $present = array_filter($pages);
        $primary = $present === [] ? null : reset($present);
        $label = ($primary['name'] ?? $item['name'] ?? $record->externalId).' ['.$record->externalId.']';

        if ($primary === null) {
            return MappingResult::error("{$label}: no saved portwest.com page. Run php artisan vendorsync:portwest-pages.");
        }

        $collection = (string) ($item['collection'] ?? '');

        if ($collection === '') {
            return MappingResult::error("{$label}: the product list gives it no category.");
        }

        $isFootwear = CategoryTree::isFootwear($collection);
        $taxClass = in_array($collection, (array) ($this->config['zero_protective_collections'] ?? []), true) ? 'zero-protective' : 'standard';

        $messages = [];
        $facts = [];
        $draftReasons = [];

        foreach ($pages as $colourCode => $page) {
            if ($page === null) {
                $messages[] = "{$label}: no saved page for colour {$colourCode}; that colour is not imported.";
            }
        }

        $colours = array_values(array_map(fn (array $page): string => (string) $page['colour'], $present));
        $features = $this->forColour((array) $primary['features'], $colours);

        $safetyClass = null;
        $safetyFeatures = [];
        $standards = $this->standards($this->forColour((array) $primary['standards'], $colours), $isFootwear, $safetyClass, $safetyFeatures, $facts);

        [$variants, $images] = $this->variants($pages, $item, $isFootwear, $taxClass, $messages);

        $messages = SkuIssues::collapse($label, $messages);

        if ($variants === []) {
            $draftReasons[] = DraftReason::NO_SELLABLE_PRICE;
            $messages[] = "{$label}: nothing can be sold at a price (draft reason no_sellable_price).";
        }

        if ($images === []) {
            $draftReasons[] = DraftReason::NO_IMAGE;
        }

        $featureText = implode(' ', $features);

        return MappingResult::product(new NormalisedProduct(
            vendorCode: self::VENDOR_CODE,
            vendorProductId: $record->externalId,
            label: $label,
            productType: CategoryTree::productType($collection),
            brand: 'Portwest',
            name: (string) $primary['name'],
            title: null,
            shortDescription: null,
            description: $primary['description'],
            keyPoints: array_slice($features, 0, self::KEY_POINTS),
            safetyClass: $safetyClass,
            features: $safetyFeatures,
            standards: $standards,
            toecap: $isFootwear ? $this->material('toe', $featureText) : null,
            midsole: $isFootwear ? $this->material('mid', $featureText) : null,
            outsole: $isFootwear ? $primary['sole'] : null,
            upper: $isFootwear ? $primary['upper'] : null,
            lining: null,
            cut: $isFootwear ? ($item['cut'] ?? null) : null,
            fastening: $isFootwear ? ($item['fastening'] ?? null) : null,
            industries: [],
            gender: 'Unisex',
            countryOfOrigin: null,
            videoUrl: null,
            certificates: [],
            pictograms: [],
            collections: [$collection],
            clearance: false,
            draftReasons: $draftReasons,
            commodityCode: null,
            relatedVendorProductIds: [],
            variants: $variants,
            images: $images,
        ), $messages, $facts);
    }

    /**
     * Portwest writes one page text for every colour, so a line can be about one colour only (`RIS 3279 TOM Issue 2 (Orange
     * Only)`, the rail industry's orange rule). It is left out when none of the colours sold is that one.
     *
     * @param  list<string>  $lines
     * @param  list<string>  $colours
     * @return list<string>
     */
    private function forColour(array $lines, array $colours): array
    {
        $kept = [];

        foreach ($lines as $line) {
            $line = (string) $line;

            if (preg_match('/\((\w+) only\)/i', $line, $match) === 1 && array_filter($colours, fn (string $colour): bool => stripos($colour, $match[1]) !== false) === []) {
                continue;
            }

            $kept[] = $line;
        }

        return $kept;
    }

    /**
     * The page's standards, tidied. On footwear the EN ISO 20345 line also gives the class and the feature codes
     * (`EN ISO 20345:2022 S7 FO SR`): the standard keeps just `EN ISO 20345:2022` (an amendment such as `+A1:2024` is left out, so
     * the facet has one value) and the rest is read once, strictly, from that line and nowhere else.
     *
     * @param  list<string>  $lines
     * @param  list<string>  $safetyFeatures
     * @param  list<array{0: string, 1: string}>  $facts
     * @return list<string>
     */
    private function standards(array $lines, bool $isFootwear, ?string &$safetyClass, array &$safetyFeatures, array &$facts): array
    {
        $standards = [];

        foreach ($lines as $line) {
            $line = trim((string) preg_replace('/\s+/', ' ', preg_replace('/:\s+/', ':', $line) ?? $line));

            if ($isFootwear && preg_match('/^(EN ISO 20345:\d{4})(?: \+A\d:\d{4})? (\S+)((?: [A-Z]+)*)$/', $line, $match) === 1) {
                $standards[] = $match[1];
                $safetyClass = SafetyClass::normalise($match[2]);
                [$safetyFeatures, $unknown] = $this->features->normalise(preg_split('/\s+/', trim($match[3])) ?: []);

                foreach ($unknown as $code) {
                    $facts[] = ['unknown_feature', $code];
                }

                continue;
            }

            if ($line !== '') {
                $standards[] = $line;
            }
        }

        return array_values(array_unique($standards));
    }

    /**
     * `Protective steel toecap` and `Steel midsole` say the material outright; anything else is left empty.
     */
    private function material(string $part, string $features): ?string
    {
        $pattern = $part === 'toe' ? '/\b(steel|composite|aluminium)\s+toe\s?cap/i' : '/\b(steel|composite|kevlar)\s+midsole/i';

        return preg_match($pattern, $features, $match) === 1 ? ucfirst(strtolower($match[1])) : null;
    }

    /**
     * @param  array<string, array<string, mixed>|null>  $pages
     * @param  array<string, mixed>  $item
     * @param  list<string|array<int, string>>  $messages
     * @return array{0: list<NormalisedVariant>, 1: list<NormalisedImage>}
     */
    private function variants(array $pages, array $item, bool $isFootwear, string $taxClass, array &$messages): array
    {
        $variants = [];
        $images = [];
        $seen = [];

        $cost = Money::toPence($item['cost'] ?? null);
        $price = $this->prices->calculate($cost, null);

        foreach ($pages as $page) {
            if ($page === null) {
                continue;
            }

            $colour = (string) $page['colour'];
            $style = (string) $page['code'].(string) $page['colour_code'];

            if ($price['price'] === null) {
                $messages[] = [SkuIssues::NO_COST, $style];

                continue;
            }

            $sizes = PortwestSizes::expand($page['size_range'], $isFootwear);

            if ($sizes === []) {
                $messages[] = [SkuIssues::UNKNOWN_SIZE, $style, (string) ($page['size_range'] ?? 'no size range')];

                continue;
            }

            foreach ($sizes as $size) {
                $variant = $this->build($page, $size, $colour, $taxClass, $isFootwear, $cost, $price);

                if ($variant === null) {
                    $messages[] = [SkuIssues::UNKNOWN_SIZE, $style.'-'.$size, $size];

                    continue;
                }

                if (isset($seen[$variant->sku])) {
                    $messages[] = [SkuIssues::DUPLICATE, $variant->vendorSku, $size];

                    continue;
                }

                $seen[$variant->sku] = true;
                $variants[] = $variant;
            }

            foreach (array_values((array) $page['images']) as $index => $url) {
                $images[] = new NormalisedImage((string) $url, $colour, match (true) {
                    $index === 0 => 'main',
                    $index === 1 => 'side',
                    default => 'detail',
                });
            }
        }

        return [$variants, $images];
    }

    /**
     * @param  array<string, mixed>  $page
     * @param  array{price: ?int, compare: ?int, sellable: bool, reason: ?string}  $price
     */
    private function build(array $page, string $size, string $colour, string $taxClass, bool $isFootwear, ?int $cost, array $price): ?NormalisedVariant
    {
        $vendorSku = $page['code'].$page['colour_code'].'-'.$size;
        $euSize = null;
        $fit = null;

        if ($isFootwear) {
            $uk = $this->sizeChart[$size] ?? null;

            if ($uk === null) {
                return null;
            }

            $euSize = $size;
            $label = ShoeSizes::name((string) $uk, (float) $size);
            $sort = ShoeSizes::sort($label);
        } else {
            $label = GarmentSizes::name($size) ?? GarmentSizes::ONE_SIZE_LABEL;
            $sort = GarmentSizes::sort($label);
            $fit = $page['fit'] ?? null;

            // A style made in more than one fit has the same waist sizes in each: the fit joins the size (`30 Short`).
            if ($fit !== null && ctype_digit($size)) {
                $label .= ' '.$fit;
                $sort += self::FIT_ORDER[$fit] ?? 0.9;
            }
        }

        return new NormalisedVariant(
            vendorSku: $vendorSku,
            sku: self::VENDOR_CODE.'-'.$vendorSku,
            ean: null,
            colour: $colour,
            colourHex: null,
            shoeSize: $label,
            sizeSort: $sort,
            euSize: $euSize,
            vendorStock: $this->stock($vendorSku),
            sellable: $price['sellable'],
            price: $price['price'],
            comparePrice: $price['compare'],
            costPrice: $cost,
            taxClass: $taxClass,
            weightKg: null,
            lengthMm: null,
            widthMm: null,
            heightMm: null,
            vendorProductName: (string) $page['name'],
            vendorColour: $colour,
            vendorSize: isset($fit) ? $size.' '.$fit : $size,
            sizeOptionHandle: $isFootwear ? 'shoe_size' : 'garment_size',
        );
    }

    /**
     * Portwest gives no stock figure. A quantity between `stock_min` and `stock_max` (40 and 100) comes from the SKU itself, so it
     * looks random across the range but is the same on every run: a repeated or forced catalogue run never moves the stock.
     */
    private function stock(string $vendorSku): int
    {
        $min = (int) ($this->config['stock_min'] ?? 40);
        $max = max($min, (int) ($this->config['stock_max'] ?? 100));

        return $min + (crc32($vendorSku) % ($max - $min + 1));
    }
}
