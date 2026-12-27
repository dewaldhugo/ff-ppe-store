<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Beeswift;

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
use App\Domain\VendorSync\Support\SkuIssues;

/**
 * Maps the rows of one Beeswift Web Group (see BeeswiftColumns for their shape) to a normalised product. A Web Group is one
 * product; each of its rows is a colour and size variant.
 *
 * What the files give and what is worked out from them is in docs/vendorsync.md (Beeswift). Nothing is invented: a safety
 * class, a feature, an EU size or a brand that the data does not state is left empty.
 */
final readonly class BeeswiftMapper implements VendorMapper
{
    public const string VENDOR_CODE = 'BS';

    /** Colour for a product the vendor gives none for. */
    public const string NO_COLOUR_LABEL = 'Standard';

    /** The leaf whose products carry the vendor's 0% VAT besides footwear: protective helmets. */
    private const string HELMET_LEAF = 'hard-hats-helmets';

    /** Footwear leaves that are shoes, not boots: a 0% rate there is reported (the contract says boots and helmets). */
    private const array SHOE_LEAVES = ['safety-shoes', 'safety-trainers', 'casual-footwear', 'sports-trainers'];

    /** A pair of words in a wellington's name that says it is a safety wellington. */
    private const string SAFETY_WORDING = '/(?<![A-Z0-9])(SAFETY|S[1-7]|SB|OB)(?![A-Z0-9])/';

    /**
     * @param  array<string, mixed>  $config  The `vendorsync.beeswift` config.
     */
    public function __construct(
        private array $config,
        private Features $features,
        private PriceCalculator $prices,
    ) {}

    public function map(RawRecord $record): MappingResult
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = array_values($record->payload['rows'] ?? []);

        if ($rows === []) {
            return MappingResult::error("Beeswift product {$record->externalId} has no rows.");
        }

        usort($rows, fn (array $a, array $b): int => strcmp((string) $a[BeeswiftColumns::ITEM], (string) $b[BeeswiftColumns::ITEM]));
        $first = $rows[0];

        // The vendor lists some items with no web data at all (no group, no category). There is nothing to build a product from.
        if ($this->text($first, BeeswiftColumns::WEB_GROUP) === null || $this->text($first, BeeswiftColumns::CATEGORY) === null) {
            return MappingResult::outOfScope('not_on_web');
        }

        $messages = [];
        $facts = [];
        $draftReasons = [];

        $brand = $this->brand($rows, $facts);
        $name = BeeswiftText::withoutBrand($this->productName($first), $brand);
        $label = trim(($brand ?? '').' '.$name)." [{$record->externalId}]";
        $text = BeeswiftFootwear::text($first);

        $collection = $this->collection($first, $text);
        $isFootwear = $collection !== null && CategoryTree::isFootwear($collection);
        $isSafetyFootwear = $collection !== null && (CategoryTree::parents()[$collection] ?? null) === 'safety-footwear';

        $facts[] = ['category', $first[BeeswiftColumns::CATEGORY].' / '.($first[BeeswiftColumns::SUB_CATEGORY] ?? '').' => '.($collection ?? 'UNMAPPED')];

        if ($collection === null) {
            $draftReasons[] = DraftReason::UNMAPPED_CATEGORY;
            $messages[] = "{$label}: category '{$first[BeeswiftColumns::CATEGORY]}' / '".($first[BeeswiftColumns::SUB_CATEGORY] ?? '')."' is not mapped to a collection (draft reason unmapped_category).";
        }

        [$variants, $images, $stats] = $this->variants($rows, $collection, $isFootwear, $messages, $facts);

        // Every row was a pack or a box: nothing to sell yet, and not a product worth creating empty.
        if ($variants === [] && $stats['packs'] > 0 && $stats['other'] === 0) {
            return MappingResult::outOfScope('pack_sizes_only', $facts, SkuIssues::collapse($label, $messages));
        }

        $noUsableSize = $variants === [] && $stats['unknown_sizes'] > 0;

        if ($noUsableSize) {
            $draftReasons[] = DraftReason::UNKNOWN_SIZE;
        }

        $costAboveRrp = SkuIssues::count($messages, SkuIssues::COST_ABOVE_RRP);
        $messages = SkuIssues::collapse($label, $messages);

        if ($variants === [] && ! $noUsableSize) {
            $draftReasons[] = DraftReason::NO_SELLABLE_PRICE;
            $messages[] = "{$label}: nothing can be sold at a price (draft reason no_sellable_price).";
        }

        if ($variants !== [] && $costAboveRrp === count($variants)) {
            $draftReasons[] = DraftReason::COST_AT_OR_ABOVE_RRP;
        }

        // The vendor is clearing the line out: sold while there is stock, drafted once every variant is both discontinued and at 0.
        $discontinued = count(array_filter($variants, fn (NormalisedVariant $v): bool => in_array($v->vendorSku, $stats['discontinued'], true)));

        if ($variants !== [] && $discontinued === count($variants) && array_sum(array_map(fn (NormalisedVariant $v): int => $v->vendorStock, $variants)) === 0) {
            $draftReasons[] = DraftReason::VENDOR_DISCONTINUED;
            $messages[] = "{$label}: discontinued by the vendor and out of stock (draft reason vendor_discontinued).";
        }

        $sales = BeeswiftText::sales($first[BeeswiftColumns::HTML_SALES_TEXT] ?? null, $first[BeeswiftColumns::SALES_TEXT] ?? null);
        $description = implode("\n\n", array_filter([$sales['prose'], ...$sales['more']]));

        $safetyClass = $isSafetyFootwear ? BeeswiftFootwear::safetyClass($text) : null;
        [$features, $unknownFeatures] = $this->features->normalise($isSafetyFootwear ? BeeswiftFootwear::features($text) : []);

        foreach ($unknownFeatures as $code) {
            $facts[] = ['unknown_feature', $code];
        }

        return MappingResult::product(new NormalisedProduct(
            vendorCode: self::VENDOR_CODE,
            vendorProductId: $record->externalId,
            label: $label,
            productType: $collection === null ? 'accessories' : CategoryTree::productType($collection),
            brand: $brand,
            name: $name,
            title: null,
            shortDescription: null,
            description: $description === '' ? null : $description,
            keyPoints: $sales['bullets'],
            safetyClass: $safetyClass,
            features: $features,
            standards: $isFootwear ? BeeswiftFootwear::standards($text) : [],
            toecap: $isSafetyFootwear ? BeeswiftFootwear::toecap($text) : null,
            midsole: null,
            outsole: null,
            upper: null,
            lining: null,
            cut: $isFootwear ? BeeswiftFootwear::cut($text) : null,
            fastening: null,
            industries: [],
            gender: $this->gender($name.' '.($first[BeeswiftColumns::DESCRIPTION] ?? '')),
            countryOfOrigin: $this->firstFilled($rows, BeeswiftColumns::COUNTRY, fn (string $value): ?string => preg_match('/^[A-Za-z]{2}$/', $value) === 1 ? strtoupper($value) : null),
            videoUrl: null,
            certificates: [],
            pictograms: [],
            collections: $collection === null ? [] : [$collection],
            clearance: false,
            draftReasons: array_values(array_unique($draftReasons)),
            commodityCode: $this->firstFilled($rows, BeeswiftColumns::TARIFF_CODE, fn (string $value): ?string => preg_match('/^\d{8,10}$/', $value) === 1 ? $value : null),
            relatedVendorProductIds: [],
            variants: $variants,
            images: array_values($images),
        ), $messages, $facts);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string|array<int, string>>  $messages
     * @param  list<array{0: string, 1: string}>  $facts
     * @return array{0: list<NormalisedVariant>, 1: array<string, NormalisedImage>, 2: array{packs: int, other: int, unknown_sizes: int, discontinued: list<string>}}
     */
    private function variants(array $rows, ?string $collection, bool $isFootwear, array &$messages, array &$facts): array
    {
        $variants = [];
        $images = [];
        $stats = ['packs' => 0, 'other' => 0, 'unknown_sizes' => 0, 'discontinued' => []];

        foreach ($rows as $row) {
            $sku = (string) $this->text($row, BeeswiftColumns::ITEM);
            $stock = is_array($row[BeeswiftColumns::STOCK] ?? null) ? $row[BeeswiftColumns::STOCK] : null;

            if ($this->isPack($row, $stock)) {
                $messages[] = [SkuIssues::NOT_SINGLE_UNIT, $sku];
                $stats['packs']++;

                continue;
            }

            $stats['other']++;

            $colour = BeeswiftText::colour($row[BeeswiftColumns::COLOUR] ?? null) ?? self::NO_COLOUR_LABEL;

            $variant = $isFootwear
                ? $this->shoeVariant($row, $stock, $colour, $collection, $messages, $facts, $stats)
                : $this->garmentVariant($row, $stock, $colour, $collection, $messages, $facts);

            if ($variant === null) {
                continue;
            }

            if (strcasecmp((string) ($row[BeeswiftColumns::DISCONTINUING] ?? ''), 'Yes') === 0) {
                $stats['discontinued'][] = $sku;
            }

            $variants[] = $variant;

            foreach ($this->images($row, $colour) as $image) {
                $images[$image->url.'|'.$image->colour] ??= $image;
            }
        }

        return [$this->withoutDuplicates($variants, $messages), $images, $stats];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  ?array<string, mixed>  $stock
     * @param  list<string|array<int, string>>  $messages
     * @param  list<array{0: string, 1: string}>  $facts
     * @param  array{packs: int, other: int, unknown_sizes: int, discontinued: list<string>}  $stats
     */
    private function shoeVariant(array $row, ?array $stock, string $colour, ?string $collection, array &$messages, array &$facts, array &$stats): ?NormalisedVariant
    {
        $sku = (string) $this->text($row, BeeswiftColumns::ITEM);
        $rawSize = (string) ($row[BeeswiftColumns::SIZE] ?? '');
        [$uk, $euFromSize] = BeeswiftFootwear::ukSize($rawSize);

        if ($uk === null) {
            $messages[] = [SkuIssues::UNKNOWN_SIZE, $sku, $rawSize === '' ? '(blank)' : $rawSize];
            $facts[] = ['unknown_size', $rawSize === '' ? '(blank)' : $rawSize];
            $stats['unknown_sizes']++;

            return null;
        }

        $eu = $euFromSize ?? BeeswiftFootwear::euSize(($row[BeeswiftColumns::DESCRIPTION] ?? '').' '.($row[BeeswiftColumns::WEB_DESCRIPTION] ?? ''), $uk);
        $sizeName = ShoeSizes::name($uk, $eu === null ? null : (float) $eu);

        return $this->build($row, $stock, $colour, $collection, $messages, $sizeName, ShoeSizes::sort($sizeName), $eu, (string) ($row[BeeswiftColumns::SIZE] ?? ''), 'shoe_size');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  ?array<string, mixed>  $stock
     * @param  list<string|array<int, string>>  $messages
     * @param  list<array{0: string, 1: string}>  $facts
     */
    private function garmentVariant(array $row, ?array $stock, string $colour, ?string $collection, array &$messages, array &$facts): ?NormalisedVariant
    {
        $sku = (string) $this->text($row, BeeswiftColumns::ITEM);
        $raw = trim((string) ($row[BeeswiftColumns::SIZE] ?? ''));

        // Excel turned a range such as `6-11` into a date serial. The description still carries the range.
        if (preg_match('/^4[4-9]\d{3}$/', $raw) === 1) {
            $range = preg_match('/(\d{1,2}(?:\.\d)?\s*-\s*\d{1,2}(?:\.\d)?)\s*$/', (string) ($row[BeeswiftColumns::DESCRIPTION] ?? ''), $match) === 1 ? (string) preg_replace('/\s+/', '', $match[1]) : null;
            $messages[] = [SkuIssues::DAMAGED_SIZE, $sku, $raw.($range === null ? '' : ' => '.$range)];
            $facts[] = ['damaged_size', $raw];
            $raw = $range ?? '';
        }

        $alias = $this->config['size_aliases'][strtoupper($raw)] ?? null;
        $size = GarmentSizes::name($alias ?? $raw) ?? GarmentSizes::ONE_SIZE_LABEL;

        return $this->build($row, $stock, $colour, $collection, $messages, $size, GarmentSizes::sort($size), null, $raw, 'garment_size');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  ?array<string, mixed>  $stock
     * @param  list<string|array<int, string>>  $messages
     */
    private function build(array $row, ?array $stock, string $colour, ?string $collection, array &$messages, string $size, float $sort, ?string $eu, string $rawSize, string $sizeHandle): ?NormalisedVariant
    {
        $sku = (string) $this->text($row, BeeswiftColumns::ITEM);

        $vatBasisPoints = $this->vatBasisPoints($row, $stock);

        if ($vatBasisPoints === null) {
            $messages[] = [SkuIssues::UNKNOWN_VAT, $sku, 'VAT '.($stock[BeeswiftColumns::STOCK_VAT_PERCENT] ?? $row[BeeswiftColumns::TAX_RATE] ?? '(none)')];

            return null;
        }

        // The stock and price list is the authority for the price; the data file's price is the same figure and is the fallback.
        $cost = Money::toPence($stock !== null ? ($stock[BeeswiftColumns::STOCK_PRICE] ?? null) : ($row[BeeswiftColumns::PRICE] ?? null));
        $price = $this->prices->calculate($cost, null);

        if ($price['price'] === null) {
            $messages[] = [SkuIssues::NO_COST, $sku];

            return null;
        }

        $taxClass = $this->taxClass($vatBasisPoints, $collection, $sku, $messages);
        $quantity = $stock === null ? 0 : max(0, (int) ($stock[BeeswiftColumns::STOCK_QTY] ?? 0));
        $weight = is_numeric($row[BeeswiftColumns::WEIGHT] ?? null) && (float) $row[BeeswiftColumns::WEIGHT] > 0 ? (float) $row[BeeswiftColumns::WEIGHT] : null;

        return new NormalisedVariant(
            vendorSku: $sku,
            sku: self::VENDOR_CODE.'-'.$sku,
            ean: $this->ean($stock[BeeswiftColumns::STOCK_BARCODE] ?? null) ?? $this->ean($row[BeeswiftColumns::BARCODE] ?? null),
            colour: $colour,
            colourHex: null,
            shoeSize: $size,
            sizeSort: $sort,
            euSize: $eu,
            vendorStock: $quantity,
            sellable: $price['sellable'],
            price: $price['price'],
            comparePrice: null,
            costPrice: $cost,
            taxClass: $taxClass,
            weightKg: $weight,
            lengthMm: null,
            widthMm: null,
            heightMm: null,
            vendorProductName: $this->text($stock ?? [], BeeswiftColumns::STOCK_DESCRIPTION) ?? (string) ($row[BeeswiftColumns::DESCRIPTION] ?? $sku),
            vendorColour: $this->text($row, BeeswiftColumns::COLOUR),
            vendorSize: $rawSize === '' ? null : $rawSize,
            sizeOptionHandle: $sizeHandle,
        );
    }

    /**
     * The vendor's own rate decides the class (docs/data-contract.md, VAT). A 0% rate is the contract's `zero-protective` on
     * footwear and helmets; a shoe or trainer at 0% is kept but reported, and a 0% rate anywhere else has no class to go to,
     * so the line is standard rated and reported.
     *
     * @param  list<string|array<int, string>>  $messages
     */
    private function taxClass(int $vatBasisPoints, ?string $collection, string $sku, array &$messages): string
    {
        if ($vatBasisPoints > 0) {
            return 'standard';
        }

        if ($collection !== null && CategoryTree::isFootwear($collection)) {
            if (in_array($collection, self::SHOE_LEAVES, true)) {
                $messages[] = [SkuIssues::ZERO_VAT_SHOE, $sku];
            }

            return 'zero-protective';
        }

        if ($collection === self::HELMET_LEAF) {
            return 'zero-protective';
        }

        $messages[] = [SkuIssues::ZERO_VAT_OTHER, $sku];

        return 'standard';
    }

    /**
     * Two rows of one colour and size cannot both be variants. Keep the one with a barcode; skip and report the other.
     *
     * @param  list<NormalisedVariant>  $variants
     * @param  list<string|array<int, string>>  $messages
     * @return list<NormalisedVariant>
     */
    private function withoutDuplicates(array $variants, array &$messages): array
    {
        $kept = [];

        foreach ($variants as $variant) {
            $key = $variant->colour.'|'.$variant->shoeSize;

            if (! isset($kept[$key])) {
                $kept[$key] = $variant;

                continue;
            }

            $keepNew = $kept[$key]->ean === null && $variant->ean !== null;
            $skipped = $keepNew ? $kept[$key] : $variant;

            if ($keepNew) {
                $kept[$key] = $variant;
            }

            $messages[] = [SkuIssues::DUPLICATE, $skipped->vendorSku, $variant->colour.' '.$variant->shoeSize];
        }

        return array_values($kept);
    }

    /**
     * A row is a pack or a box when its unit of measure or pack size is anything but a single item, in either file. What the
     * price covers on such a row is not stated, so it is not imported.
     *
     * @param  array<string, mixed>  $row
     * @param  ?array<string, mixed>  $stock
     */
    private function isPack(array $row, ?array $stock): bool
    {
        $values = [
            $row[BeeswiftColumns::UOM_UNIT] ?? null,
            $row[BeeswiftColumns::PACK_SIZE] ?? null,
            $stock[BeeswiftColumns::STOCK_UOM] ?? null,
            $stock[BeeswiftColumns::STOCK_PACK_SIZE] ?? null,
        ];

        foreach ($values as $value) {
            if (is_numeric($value) && (float) $value !== 1.0) {
                return true;
            }
        }

        return false;
    }

    /**
     * The collection handle of the row's category and sub category, or null when the product has no place in the tree.
     *
     * @param  array<string, mixed>  $row
     */
    private function collection(array $row, string $text): ?string
    {
        $map = $this->config['categories'][$this->text($row, BeeswiftColumns::CATEGORY)] ?? null;

        if (! is_array($map)) {
            return null;
        }

        $sub = (string) ($this->text($row, BeeswiftColumns::SUB_CATEGORY) ?? '');
        $target = array_key_exists($sub, $map) ? $map[$sub] : ($map['*'] ?? null);

        if (is_array($target)) {
            return $this->isSafetyWording($text) ? ($target['safety'] ?? null) : ($target['plain'] ?? null);
        }

        return is_string($target) && $target !== '' ? $target : null;
    }

    /**
     * Whether a wellington's own wording says it is a safety wellington (`SAFETY`, `S5`, `SB`).
     */
    private function isSafetyWording(string $text): bool
    {
        return preg_match(self::SAFETY_WORDING, $text) === 1;
    }

    /**
     * The brand named by the logo the data file points at: the file name without its extension, looked up in the brand map.
     * A group's rows can point at different logos; the most common one wins. An unlisted logo gives no brand and is reported.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array{0: string, 1: string}>  $facts
     */
    private function brand(array $rows, array &$facts): ?string
    {
        $stems = [];

        foreach ($rows as $row) {
            $url = (string) ($row[BeeswiftColumns::BRAND] ?? '');
            $stem = strtolower((string) pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME));
            $stems[$stem] = ($stems[$stem] ?? 0) + 1;
        }

        arsort($stems);
        $stem = (string) array_key_first($stems);
        $map = $this->config['brand_map'] ?? [];

        if (array_key_exists($stem, $map)) {
            return $map[$stem];
        }

        $facts[] = ['unmapped_brand', $stem];

        return null;
    }

    /**
     * @param  array<string, mixed>  $first
     */
    private function productName(array $first): string
    {
        foreach ([BeeswiftColumns::WEB_GROUP_DESCRIPTION, BeeswiftColumns::WEB_DESCRIPTION, BeeswiftColumns::DESCRIPTION] as $column) {
            $name = BeeswiftText::name($first[$column] ?? null, $this->config['acronyms'] ?? []);

            if ($name !== '') {
                return $name;
            }
        }

        return (string) $first[BeeswiftColumns::WEB_GROUP];
    }

    private function gender(string $words): string
    {
        return match (true) {
            preg_match('/\b(LADIES|WOMENS?|WOMEN\'S|FEMALE)\b/i', $words) === 1 => 'Women',
            preg_match('/\b(MENS|MEN\'S|MALE)\b/i', $words) === 1 => 'Men',
            default => 'Unisex',
        };
    }

    /**
     * The main picture and the extra pictures of a row. The extras are relative paths with a backslash
     * (`Extra\SFTGRABL_1.jpg`) and are served under the images folder. A bare folder URL (the data file has a few) is no image.
     *
     * @param  array<string, mixed>  $row
     * @return list<NormalisedImage>
     */
    private function images(array $row, string $colour): array
    {
        $base = rtrim((string) ($this->config['images_base'] ?? ''), '/').'/';
        $images = [];

        $main = trim((string) ($row[BeeswiftColumns::IMAGE] ?? ''));

        if ($this->isImageUrl($main)) {
            $images[] = new NormalisedImage($main, $colour, 'main');
        }

        foreach (explode(',', (string) ($row[BeeswiftColumns::EXTRA_IMAGES] ?? '')) as $extra) {
            $path = str_replace('\\', '/', trim($extra));

            if ($path === '') {
                continue;
            }

            $url = preg_match('#^https?://#i', $path) === 1 ? $path : $base.ltrim($path, '/');

            if ($this->isImageUrl($url)) {
                $images[] = new NormalisedImage($url, $colour, 'detail');
            }
        }

        return $images;
    }

    private function isImageUrl(string $url): bool
    {
        return preg_match('#^https?://[^\s]+\.(jpe?g|png|webp|gif)$#i', $url) === 1;
    }

    /**
     * 20% or 0%, from the stock and price list's own `VatPercent`, or the data file's tax code (1 is standard, 2 is zero). When
     * neither says (the list has come without that column), 20%. Null is a rate that is stated and is not one of the two.
     *
     * @param  array<string, mixed>  $row
     * @param  ?array<string, mixed>  $stock
     */
    private function vatBasisPoints(array $row, ?array $stock): ?int
    {
        $percent = trim((string) ($stock[BeeswiftColumns::STOCK_VAT_PERCENT] ?? ''));

        if ($percent !== '' && is_numeric($percent)) {
            $basisPoints = (int) round((float) $percent * 100);

            return in_array($basisPoints, [0, 2000], true) ? $basisPoints : null;
        }

        return match (trim((string) ($row[BeeswiftColumns::TAX_RATE] ?? ''))) {
            '1', '' => 2000,
            '2' => 0,
            default => null,
        };
    }

    /**
     * A barcode of 8 to 14 digits (EAN-8, UPC, EAN-13, GTIN-14); anything else is not stored.
     */
    private function ean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^\d{8,14}$/', $value) === 1 ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function text(array $row, string $column): ?string
    {
        $value = trim((string) ($row[$column] ?? ''));

        return $value === '' ? null : $value;
    }

    /**
     * The first value among the rows that is filled and that `$accept` returns something for.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  callable(string): ?string  $accept
     */
    private function firstFilled(array $rows, string $column, callable $accept): ?string
    {
        foreach ($rows as $row) {
            $value = $this->text($row, $column);

            if ($value !== null && ($accepted = $accept($value)) !== null) {
                return $accepted;
            }
        }

        return null;
    }
}
