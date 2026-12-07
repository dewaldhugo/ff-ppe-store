<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Stanley;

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
 * Maps one style of the Stanley price list (every colour row `StanleySource` found for it, each with its own size rows from
 * `BarCodes`) to a normalised product.
 *
 * The price list and barcodes give only a code, a name, a safety rating, a cost, and sizes and EANs: nowhere near the data
 * contract's full set of attributes. Everything else (description, key points, construction detail, which colour the sales
 * deck photographed) is hand-authored in `config('vendorsync.stanley.styles')` from the deck, keyed by style: see
 * docs/vendorsync.md, Stanley.
 */
final readonly class StanleyMapper implements VendorMapper
{
    public const string VENDOR_CODE = 'ST';

    /**
     * @param  array<string, mixed>  $config  The `vendorsync.stanley` config.
     */
    public function __construct(
        private array $config,
        private Features $features,
        private PriceCalculator $prices,
    ) {}

    public function map(RawRecord $record): MappingResult
    {
        /** @var list<array<string, mixed>> $colours */
        $colours = $record->payload['colours'] ?? [];

        if ($colours === []) {
            return MappingResult::error("Stanley style {$record->externalId} has no colour rows.");
        }

        $style = $this->config['styles'][$record->externalId] ?? null;
        $label = ($style['name'] ?? $colours[0]['name']).' ['.$record->externalId.']';

        $messages = [];
        $facts = [];
        $draftReasons = [];

        $collection = $style['collection'] ?? null;

        if ($collection === null) {
            $draftReasons[] = DraftReason::UNMAPPED_CATEGORY;
            $facts[] = ['unmapped_style', $record->externalId];
            $messages[] = "{$label}: style {$record->externalId} is not in the Stanley style list (draft reason unmapped_category).";
        }

        $isFootwear = $collection !== null && CategoryTree::isFootwear($collection);
        $taxClass = $collection === 'safety-boots' ? 'zero-protective' : 'standard';

        $safetyClass = null;
        $safetyFeatures = [];

        if ($isFootwear) {
            $tokens = preg_split('/\s+/', trim((string) $colours[0]['safetyRating'])) ?: [];
            $safetyClass = SafetyClass::normalise(array_shift($tokens));
            [$safetyFeatures, $unknownFeatures] = $this->features->normalise($tokens);

            foreach ($unknownFeatures as $code) {
                $facts[] = ['unknown_feature', $code];
            }
        }

        [$variants, $images] = $this->variants($colours, $style, $isFootwear, $taxClass, $messages, $facts);

        $messages = SkuIssues::collapse($label, $messages);

        if ($variants === []) {
            $draftReasons[] = DraftReason::NO_SELLABLE_PRICE;
            $messages[] = "{$label}: nothing can be sold at a price (draft reason no_sellable_price).";
        }

        if ($images === []) {
            $draftReasons[] = DraftReason::NO_IMAGE;
        }

        return MappingResult::product(new NormalisedProduct(
            vendorCode: self::VENDOR_CODE,
            vendorProductId: $record->externalId,
            label: $label,
            productType: $collection === null ? 'accessories' : CategoryTree::productType($collection),
            brand: 'Stanley',
            name: (string) ($style['name'] ?? $colours[0]['name']),
            title: null,
            shortDescription: null,
            description: $style['description'] ?? null,
            keyPoints: $style['key_points'] ?? [],
            safetyClass: $safetyClass,
            features: $safetyFeatures,
            standards: [],
            toecap: $isFootwear ? ($style['toecap'] ?? null) : null,
            midsole: $isFootwear ? ($style['midsole'] ?? null) : null,
            outsole: $isFootwear ? ($style['outsole'] ?? null) : null,
            upper: $isFootwear ? ($style['upper'] ?? null) : null,
            lining: null,
            cut: $isFootwear ? ($style['cut'] ?? null) : null,
            fastening: $isFootwear ? ($style['fastening'] ?? null) : null,
            industries: [],
            gender: 'Unisex',
            countryOfOrigin: null,
            videoUrl: null,
            certificates: [],
            pictograms: [],
            collections: $collection === null ? [] : [$collection],
            clearance: false,
            draftReasons: array_values(array_unique($draftReasons)),
            commodityCode: null,
            relatedVendorProductIds: [],
            variants: $variants,
            images: $images,
        ), $messages, $facts);
    }

    /**
     * @param  list<array<string, mixed>>  $colours
     * @param  ?array<string, mixed>  $style
     * @param  list<string|array<int, string>>  $messages
     * @param  list<array{0: string, 1: string}>  $facts
     * @return array{0: list<NormalisedVariant>, 1: list<NormalisedImage>}
     */
    private function variants(array $colours, ?array $style, bool $isFootwear, string $taxClass, array &$messages, array &$facts): array
    {
        $variants = [];
        $images = [];

        foreach ($colours as $row) {
            $colourName = $this->config['colour_codes'][$row['colourCode']] ?? null;

            if ($colourName === null) {
                $messages[] = [SkuIssues::NO_COLOUR, $row['code']];
                $facts[] = ['unknown_colour_code', $row['colourCode']];

                continue;
            }

            $cost = Money::toPence($row['cost']);
            $price = $this->prices->calculate($cost, null);

            if ($price['price'] === null) {
                $messages[] = [SkuIssues::NO_COST, $row['code']];

                continue;
            }

            $sizes = $row['sizes'] === [] ? [['code' => $row['code'], 'size' => null, 'ean' => '']] : $row['sizes'];

            foreach ($sizes as $sizeRow) {
                $variants[] = $this->build($row, $sizeRow, $colourName, $taxClass, $isFootwear, $cost, $price);
            }

            /** @var list<string> $imageFiles */
            $imageFiles = $style['images'][$colourName] ?? [];

            foreach ($imageFiles as $index => $imageFile) {
                $url = rtrim((string) ($this->config['images_base'] ?? ''), '/').'/'.$imageFile;
                $images[] = new NormalisedImage($url, $colourName, $index === 0 ? 'main' : 'detail');
            }
        }

        return [$variants, $images];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array{code: string, size: ?string, ean: string}  $sizeRow
     * @param  array{price: ?int, compare: ?int, sellable: bool, reason: ?string}  $price
     */
    private function build(array $row, array $sizeRow, string $colourName, string $taxClass, bool $isFootwear, ?int $cost, array $price): NormalisedVariant
    {
        $raw = $sizeRow['size'];
        $sizeOptionHandle = $isFootwear ? 'shoe_size' : 'garment_size';

        if ($isFootwear) {
            $uk = $raw ?? '';
            $size = ShoeSizes::name($uk, null);
            $sort = ShoeSizes::sort($size);
        } else {
            $size = $raw === null ? GarmentSizes::ONE_SIZE_LABEL : (GarmentSizes::name($raw) ?? GarmentSizes::ONE_SIZE_LABEL);
            $sort = GarmentSizes::sort($size);
        }

        return new NormalisedVariant(
            vendorSku: $sizeRow['code'],
            sku: self::VENDOR_CODE.'-'.$sizeRow['code'],
            ean: $this->ean($sizeRow['ean']),
            colour: $colourName,
            colourHex: null,
            shoeSize: $size,
            sizeSort: $sort,
            euSize: null,
            vendorStock: (int) ($this->config['placeholder_stock'] ?? 0),
            sellable: $price['sellable'],
            price: $price['price'],
            comparePrice: $price['compare'],
            costPrice: $cost,
            taxClass: $taxClass,
            weightKg: null,
            lengthMm: null,
            widthMm: null,
            heightMm: null,
            vendorProductName: (string) $row['name'],
            vendorColour: $colourName,
            vendorSize: $raw,
            sizeOptionHandle: $sizeOptionHandle,
        );
    }

    /**
     * A barcode of 8 to 14 digits (EAN-8, UPC, EAN-13, GTIN-14); anything else is not stored.
     */
    private function ean(string $value): ?string
    {
        $value = trim($value);

        return preg_match('/^\d{8,14}$/', $value) === 1 ? $value : null;
    }
}
