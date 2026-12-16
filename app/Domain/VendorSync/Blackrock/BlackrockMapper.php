<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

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
 * Maps one Blackrock source record (BlackrockColumns describes its payload) to a normalised product. The record is the rows of
 * the price list that share a product name and packing; each row is a colour and size variant.
 *
 * What it does. The price list gives the product, its variants and its price; the website page, when the source found one for the
 * product (BlackrockPageMatcher), adds the description, the key points and, on footwear, the safety class, features, standards and
 * toe cap (no image or video yet):
 * - The category is the price list section, split by the product's name where a section mixes kinds (`vendorsync.blackrock.categories`).
 *   A section the config does not place drafts the product (`unmapped_category`).
 * - Footwear is sized on the shoe scale (UK size, with the EU size the description states). Everything else is a garment size, kept as
 *   the vendor gives it (a glove's `08` is `8`); a trouser's leg length joins the size (`32 Regular`). No size is One Size.
 * - The colour is the one in the description, else `Standard`.
 * - The price is the cost times the vendor's markup. The cost is per pair or per item, as the price list says it: the purchase multiple
 *   is how the vendor sells a carton, not what the price covers, so it is not used. There is no RRP, so no compare price.
 * - Every variant is standard rated: Blackrock is one flat 20%.
 * - Stock is the stock report's available stock; a SKU the report does not list has none.
 */
final readonly class BlackrockMapper implements VendorMapper
{
    public const string VENDOR_CODE = 'BR';

    /** Colour for a product the vendor gives none for. */
    public const string NO_COLOUR_LABEL = 'Standard';

    /** Where a leg length sorts after the waist it belongs to. */
    private const array LEG_ORDER = ['Short' => 0.1, 'Regular' => 0.2, 'Long' => 0.3];

    /**
     * @param  array<string, mixed>  $config  The `vendorsync.blackrock` config.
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
            return MappingResult::error("Blackrock product {$record->externalId} has no rows.");
        }

        usort($rows, fn (array $a, array $b): int => strcmp((string) $a['item'], (string) $b['item']));

        $stem = (string) $record->payload['stem'];
        $packaging = $record->payload['packaging'] ?? null;
        $name = ($record->payload['sharedName'] ?? false) && $packaging !== null ? "{$stem} ({$packaging})" : $stem;
        $label = BlackrockColumns::BRAND_NAME." {$name} [{$record->externalId}]";
        $section = (string) ($record->payload['sections'][0] ?? '');

        $messages = [];
        $facts = [];
        $draftReasons = [];

        $collection = $this->collection($section, $stem);
        $isFootwear = $collection !== null && CategoryTree::isFootwear($collection);

        $facts[] = ['category', $section.' => '.($collection ?? 'UNMAPPED')];

        if ($collection === null) {
            $draftReasons[] = DraftReason::UNMAPPED_CATEGORY;
            $messages[] = "{$label}: section '{$section}' does not place this product in a collection (draft reason unmapped_category).";
        }

        $page = is_array($record->payload['page'] ?? null) ? $record->payload['page'] : null;
        $isSafetyFootwear = $collection !== null && (CategoryTree::parents()[$collection] ?? null) === 'safety-footwear';
        $facts[] = ['website_page', $page === null ? 'none' : (string) ($record->payload['pageBy'] ?? 'matched')];

        if (is_string($record->payload['pageIssue'] ?? null)) {
            $messages[] = "{$label}: not enriched from the website, {$record->payload['pageIssue']}.";
            $facts[] = ['page_issue', $record->payload['pageIssue']];
        }

        $stats = ['unknown_sizes' => 0];
        $variants = [];

        foreach ($rows as $row) {
            $variant = $isFootwear
                ? $this->shoeVariant($row, $messages, $facts, $stats)
                : $this->garmentVariant($row, $messages);

            if ($variant !== null) {
                $variants[] = $variant;
            }
        }

        $variants = $this->withoutDuplicates($variants, $messages);
        $messages = SkuIssues::collapse($label, $messages);

        if ($variants === []) {
            $draftReasons[] = $stats['unknown_sizes'] > 0 ? DraftReason::UNKNOWN_SIZE : DraftReason::NO_SELLABLE_PRICE;
            $messages[] = "{$label}: nothing can be sold at a price (draft reason ".end($draftReasons).').';
        }

        $enrichment = $this->enrichment($page, $isSafetyFootwear, $facts);

        return MappingResult::product(new NormalisedProduct(
            vendorCode: self::VENDOR_CODE,
            vendorProductId: $record->externalId,
            label: $label,
            productType: $collection === null ? 'accessories' : CategoryTree::productType($collection),
            brand: BlackrockColumns::BRAND_NAME,
            name: $name,
            title: null,
            shortDescription: null,
            description: $enrichment['description'],
            keyPoints: $enrichment['keyPoints'],
            safetyClass: $enrichment['safetyClass'],
            features: $enrichment['features'],
            standards: $enrichment['standards'],
            toecap: $enrichment['toecap'],
            midsole: null,
            outsole: null,
            upper: null,
            lining: null,
            cut: null,
            fastening: null,
            industries: [],
            gender: preg_match('/\b(ladies|womens?|women\'s)\b/i', $stem) === 1 ? 'Women' : 'Unisex',
            countryOfOrigin: null,
            videoUrl: $this->video($page),
            certificates: [],
            pictograms: $enrichment['pictograms'],
            collections: $collection === null ? [] : [$collection],
            clearance: false,
            draftReasons: array_values(array_unique($draftReasons)),
            commodityCode: null,
            relatedVendorProductIds: [],
            variants: $variants,
            images: $this->images($page, $variants, $facts),
        ), $messages, $facts);
    }

    /**
     * What the website page adds. Nothing without a page. The description and key points are the page's own words; the safety class,
     * features, standards and toe cap are read from its rating line and feature labels, on safety footwear only (as for the other
     * vendors), and only what the page states. A feature label with no contract code is kept as a key point and reported.
     *
     * @param  ?array<string, mixed>  $page
     * @param  list<array{0: string, 1: string}>  $facts
     * @return array{description: ?string, keyPoints: list<string>, safetyClass: ?string, features: list<string>, standards: list<string>, toecap: ?string}
     */
    private function enrichment(?array $page, bool $isSafetyFootwear, array &$facts): array
    {
        $none = ['description' => null, 'keyPoints' => [], 'safetyClass' => null, 'features' => [], 'standards' => [], 'toecap' => null, 'pictograms' => []];

        if ($page === null) {
            return $none;
        }

        $rating = $this->text($page['rating'] ?? null);
        $rating = $rating !== null && preg_match('/^n\/?a$/i', $rating) === 1 ? null : $rating;

        // The "Safety rating ..." bullet is the rating line again, which has its own block on the product page.
        $keyPoints = array_values(array_filter(
            array_map(strval(...), (array) ($page['bullets'] ?? [])),
            fn (string $bullet): bool => preg_match('/^safety rating/i', $bullet) !== 1,
        ));

        $codes = $isSafetyFootwear ? BlackrockFootwear::features($rating) : [];
        $structural = array_map('mb_strtolower', $this->config['structural_labels'] ?? []);
        $ignored = array_map('mb_strtolower', $this->config['ignored_labels'] ?? []);
        $iconLabels = array_map('mb_strtolower', array_keys((array) ($this->config['pictogram_labels'] ?? [])));
        $hasToeCap = false;
        $labelPoints = [];
        $labels = [];

        foreach ($this->featureLabels($page, $keyPoints, $isSafetyFootwear) as $feature) {
            $label = $this->text($feature['label'] ?? null);

            if ($label === null || in_array(mb_strtolower($label), $ignored, true)) {
                continue;
            }

            $labels[] = $label;

            if (mb_strtolower($label) === 'toe cap') {
                $hasToeCap = true;
            }

            if (in_array(mb_strtolower($label), $structural, true)) {
                continue;
            }

            $code = $this->config['feature_labels'][$label] ?? null;

            if ($isSafetyFootwear && is_string($code)) {
                $codes[] = $code;

                continue;
            }

            // Shown in the Features grid, so it is listed there and not again as a key point.
            if (in_array(mb_strtolower($label), $iconLabels, true)) {
                continue;
            }

            $facts[] = ['unmapped_feature_label', $label];

            if (! in_array(mb_strtolower($label), array_map('mb_strtolower', [...$keyPoints, ...$labelPoints]), true)) {
                $labelPoints[] = $label;
            }
        }

        // A feature label that no code or icon carries is only ever a key point, so it must not be cut by the limit of ten: the
        // page's own bullets give way to it.
        $keyPoints = [...array_slice($keyPoints, 0, max(0, 10 - count($labelPoints))), ...array_slice($labelPoints, 0, 10)];

        [$features, $unknown] = $this->features->normalise(BlackrockFootwear::withoutRedundantSlip($codes));

        foreach ($unknown as $code) {
            $facts[] = ['unknown_feature', $code];
        }

        $text = implode(' ', [...array_map(strval(...), (array) ($page['bullets'] ?? [])), (string) ($page['description'] ?? '')]);

        $toecap = $isSafetyFootwear && $hasToeCap ? BlackrockFootwear::toecap($text) : null;

        return [
            'description' => $this->text($page['description'] ?? null),
            'keyPoints' => $keyPoints,
            'safetyClass' => $isSafetyFootwear ? BlackrockFootwear::safetyClass($rating) : null,
            'features' => $features,
            'standards' => $isSafetyFootwear ? BlackrockFootwear::standards($rating) : [],
            'toecap' => $toecap,
            'pictograms' => $this->pictograms($labels, $toecap),
        ];
    }

    /**
     * The feature labels of a page. A brand page lists them. Rodo's shop has none, so for footwear they are read from the key
     * points by the patterns of `vendorsync.blackrock.rodo.feature_words`, in the order the points state them.
     *
     * @param  array<string, mixed>  $page
     * @param  list<string>  $keyPoints
     * @return list<array{label: string}>
     */
    private function featureLabels(array $page, array $keyPoints, bool $isSafetyFootwear): array
    {
        if (($page['source'] ?? null) !== 'rodo') {
            return (array) ($page['features'] ?? []);
        }

        $labels = [];

        foreach ($isSafetyFootwear ? $keyPoints : [] as $point) {
            foreach ((array) ($this->config['rodo']['feature_words'] ?? []) as $label => $pattern) {
                if (! isset($labels[$label]) && preg_match((string) $pattern, $point) === 1) {
                    $labels[$label] = ['label' => (string) $label];
                }
            }
        }

        return array_values($labels);
    }

    /**
     * The Features grid of the product page (the pictograms Safety Jogger products have): one `name|Label` entry for each feature
     * label of the page that has an icon in `pictogram_labels`, in the page's order, captioned in Blackrock's own words (the toe
     * cap says its material when the text does). Only what the brand lists is shown, never worked out from the safety class.
     *
     * @param  list<string>  $labels
     * @return list<string>
     */
    private function pictograms(array $labels, ?string $toecap): array
    {
        $icons = [];

        foreach ((array) ($this->config['pictogram_labels'] ?? []) as $label => $icon) {
            $icons[mb_strtolower((string) $label)] = (string) $icon;
        }

        $entries = [];

        foreach ($labels as $label) {
            $icon = $icons[mb_strtolower($label)] ?? null;

            if ($icon === null) {
                continue;
            }

            $caption = mb_strtolower($label) === 'toe cap' && $toecap !== null ? $toecap.' toe cap' : $label;
            $entries[$icon] ??= $icon.'|'.$caption;
        }

        return array_values($entries);
    }

    /**
     * The page's pictures, each given to the colour it shows, the first of each colour as its main picture and the rest as detail.
     *
     * A product of one colour owns every picture. For several colours a picture is placed by (1) its alt text when that is a colour of
     * the product (the page's main picture is named after its colour), then (2) the front of its file name (`CF33_02.jpg` is the code
     * `CF33`, the front of that colour's SKUs). A picture that neither places, such as a 100 px `thumb_` crop, is left out and reported:
     * it is never given to a colour on a guess.
     *
     * @param  ?array<string, mixed>  $page
     * @param  list<NormalisedVariant>  $variants
     * @param  list<array{0: string, 1: string}>  $facts
     * @return list<NormalisedImage>
     */
    private function images(?array $page, array $variants, array &$facts): array
    {
        if ($page === null || $variants === []) {
            return [];
        }

        $colours = array_values(array_unique(array_map(fn (NormalisedVariant $variant): string => $variant->colour, $variants)));
        $images = [];
        $seen = [];
        $hasMain = [];

        foreach ((array) ($page['images'] ?? []) as $image) {
            $url = $this->text($image['url'] ?? null);
            $name = $this->text($image['name'] ?? null);

            if ($url === null || ($name !== null && preg_match('/^thumb_/i', $name) === 1)) {
                continue;
            }

            $colour = count($colours) === 1 ? $colours[0] : $this->pictureColour($name, $colours, $variants);

            if ($colour === null) {
                $facts[] = ['unplaced_image', $name ?? $url];

                continue;
            }

            if (isset($seen[$url.'|'.$colour])) {
                continue;
            }

            $seen[$url.'|'.$colour] = true;
            $fallback = $this->text($image['fallback'] ?? null);
            $images[] = new NormalisedImage(
                $url,
                $colour,
                isset($hasMain[$colour]) ? 'detail' : 'main',
                $fallback !== $url ? $fallback : null,
            );
            $hasMain[$colour] = true;
        }

        return $images;
    }

    /**
     * The page's product video: a direct https link to an MP4 or WebM file on the brand's own site, linked and never copied. The
     * storefront plays it (`VideoLink`); anything else the page might hold is left out.
     *
     * @param  ?array<string, mixed>  $page
     */
    private function video(?array $page): ?string
    {
        $url = $this->text($page['video'] ?? null);

        return $url !== null && preg_match('#^https://[^\s?\#]+\.(?:mp4|webm)$#i', $url) === 1 ? $url : null;
    }

    /**
     * @param  list<string>  $colours
     * @param  list<NormalisedVariant>  $variants
     */
    private function pictureColour(?string $name, array $colours, array $variants): ?string
    {
        if ($name === null) {
            return null;
        }

        foreach ($colours as $colour) {
            if (strcasecmp($colour, $name) === 0) {
                return $colour;
            }
        }

        $code = (string) strstr($name, '_', true);
        $shown = [];

        foreach ($variants as $variant) {
            if (BlackrockPageMatcher::belongsTo($code, $variant->vendorSku)) {
                $shown[$variant->colour] = true;
            }
        }

        return count($shown) === 1 ? (string) array_key_first($shown) : null;
    }

    /**
     * The collection handle for a price list section and product name, or null when the config places neither. A section is
     * either one handle, or a list of `pattern => handle` tried in order against the product's name, with `*` the handle when no
     * pattern matches (no `*` leaves such a product unplaced).
     */
    private function collection(string $section, string $stem): ?string
    {
        $target = $this->config['categories'][$section] ?? null;

        if (is_string($target)) {
            return $target !== '' ? $target : null;
        }

        if (! is_array($target)) {
            return null;
        }

        foreach ($target as $pattern => $handle) {
            if ($pattern !== '*' && preg_match((string) $pattern, $stem) === 1) {
                return $handle;
            }
        }

        return $target['*'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string|array<int, string>>  $messages
     * @param  list<array{0: string, 1: string}>  $facts
     * @param  array{unknown_sizes: int}  $stats
     */
    private function shoeVariant(array $row, array &$messages, array &$facts, array &$stats): ?NormalisedVariant
    {
        $sku = (string) $row['item'];
        $eu = $this->text($row['eu'] ?? null);
        $uk = $this->text($row['uk'] ?? null);
        $uk = $uk === null ? ($eu === null ? null : ShoeSizes::ukFor($eu)) : $this->withoutLeadingZero($uk);

        if ($uk === null) {
            $raw = $this->text($row['size'] ?? null) ?? '(blank)';
            $messages[] = [SkuIssues::UNKNOWN_SIZE, $sku, $raw];
            $facts[] = ['unknown_size', $raw];
            $stats['unknown_sizes']++;

            return null;
        }

        $size = ShoeSizes::name($uk, $eu === null ? null : (float) $eu);

        return $this->build($row, $messages, $size, ShoeSizes::sort($size), $eu, 'shoe_size');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string|array<int, string>>  $messages
     */
    private function garmentVariant(array $row, array &$messages): ?NormalisedVariant
    {
        $raw = $this->withoutLeadingZero((string) ($this->text($row['size'] ?? null) ?? ''));
        $size = GarmentSizes::name($raw) ?? GarmentSizes::ONE_SIZE_LABEL;
        $sort = GarmentSizes::sort($size);

        // A trouser's waist and leg are one choice: `32 Regular`, sorted by waist and then by leg.
        $leg = $this->text($row['leg'] ?? null);

        if ($leg !== null && isset(self::LEG_ORDER[$leg])) {
            $size = $size === GarmentSizes::ONE_SIZE_LABEL ? $leg : "{$size} {$leg}";
            $sort += self::LEG_ORDER[$leg];
        }

        return $this->build($row, $messages, $size, $sort, null, 'garment_size');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string|array<int, string>>  $messages
     */
    private function build(array $row, array &$messages, string $size, float $sort, ?string $eu, string $sizeHandle): ?NormalisedVariant
    {
        $sku = (string) $row['item'];
        $cost = Money::toPence($row['price'] ?? null);
        $price = $this->prices->calculate($cost, null);

        if ($price['price'] === null) {
            $messages[] = [SkuIssues::NO_COST, $sku];

            return null;
        }

        $stock = is_array($row['stock'] ?? null) ? $row['stock'] : null;
        $quantity = $stock === null ? 0 : BlackrockStockReport::quantity($stock['qty'] ?? null);
        $rawSize = $this->text($row['size'] ?? null);

        return new NormalisedVariant(
            vendorSku: $sku,
            sku: self::VENDOR_CODE.'-'.$sku,
            ean: $this->ean($row['barcode'] ?? null) ?? $this->ean($stock['barcode'] ?? null),
            colour: $this->colour($row['colour'] ?? null),
            colourHex: null,
            shoeSize: $size,
            sizeSort: $sort,
            euSize: $eu,
            vendorStock: $quantity,
            sellable: $price['sellable'],
            price: $price['price'],
            comparePrice: null,
            costPrice: $cost,
            taxClass: 'standard',
            weightKg: null,
            lengthMm: null,
            widthMm: null,
            heightMm: null,
            vendorProductName: (string) ($row['description'] ?? $sku),
            vendorColour: $this->text($row['colour'] ?? null),
            vendorSize: $rawSize,
            sizeOptionHandle: $sizeHandle,
        );
    }

    /**
     * Two rows of one colour and size cannot both be variants. The first by item number is kept; the other is skipped and
     * reported, because Rodo's list says nothing about which is right.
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

            if (isset($kept[$key])) {
                $messages[] = [SkuIssues::DUPLICATE, $variant->vendorSku, $variant->colour.' '.$variant->shoeSize];

                continue;
            }

            $kept[$key] = $variant;
        }

        return array_values($kept);
    }

    /** `black/grey` and `Black/Grey` are one colour; each part is written with a capital. */
    private function colour(mixed $value): string
    {
        $value = $this->text($value);

        if ($value === null) {
            return self::NO_COLOUR_LABEL;
        }

        return implode('/', array_map(
            fn (string $part): string => mb_convert_case(trim($part), MB_CASE_TITLE),
            explode('/', $value),
        ));
    }

    /** `08` is `8` and `06.5` is `6.5`; a size with no leading zero, or a range such as `4-6 years`, is left alone. */
    private function withoutLeadingZero(string $size): string
    {
        return (string) preg_replace('/^0+(?=\d)/', '', trim($size));
    }

    /** A barcode of 8 to 14 digits (EAN-8, UPC, EAN-13, GTIN-14); anything else is not stored. */
    private function ean(mixed $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^\d{8,14}$/', $value) === 1 ? $value : null;
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
