<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Stanley;

/**
 * Column header text of the two sheets `StanleySource` reads from the one workbook (docs/vendorsync.md, Stanley).
 */
final class StanleyColumns
{
    // PriceList: one row per product code (style + colour), with its cost and safety rating. No stock quantity exists
    // anywhere in the workbook (docs/vendorsync.md, Stanley).
    public const string PRICE_LIST_SHEET = 'PriceList';

    public const string PRODUCT_CODE = 'Product Code';

    public const string PRODUCT = 'Product';

    public const string SAFETY_RATING = 'Safety Rating';

    public const string COST = 'UK Wholesale Cost';

    public const array REQUIRED_PRICE_LIST = [self::PRODUCT_CODE, self::PRODUCT, self::COST];

    // BarCodes: one row per sellable size of a product code, the authoritative source of sizes and EANs.
    public const string BAR_CODES_SHEET = 'BarCodes';

    public const string ITEM_CODE = 'Item Code';

    public const string ITEM = 'Item';

    public const string EAN = 'EAN-13 Barcode';

    public const array REQUIRED_BAR_CODES = [self::ITEM_CODE, self::ITEM, self::EAN];
}
