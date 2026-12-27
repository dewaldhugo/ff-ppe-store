<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Beeswift;

/**
 * The column names of the two Beeswift files, and the shape of one mapper row.
 *
 * A Beeswift product is a Web Group of the product data file (Excel). Each of its rows is one SKU, keyed by the data file's own
 * header names, with one extra key, `Stock`: the same SKU's row of the stock and price list (CSV), keyed by its own header
 * names, or null when the list does not have the SKU. So a record's payload is
 *
 *     ['rows' => [ ['Item-no' => 'SFTGRABL46T', 'Web Group' => 'SFTGRA', ..., 'Stock' => ['QTY' => '10', 'Price' => '18.10', ...]], ... ]]
 *
 * Everything is a string, as it was read.
 */
final class BeeswiftColumns
{
    // Product data file (Excel).
    public const string ITEM = 'Item-no';

    public const string DESCRIPTION = 'Description';

    public const string BRAND = 'Brand';

    public const string IMAGE = 'Image File';

    public const string EXTRA_IMAGES = 'Extra Image Files';

    public const string WEIGHT = 'Weight';

    public const string UOM_UNIT = 'UOM Unit';

    public const string PRICE = 'Price';

    public const string TAX_RATE = 'Tax Rate';

    public const string PACK_SIZE = 'Pack Size';

    public const string SALES_TEXT = 'Sales Text';

    public const string BARCODE = 'Barcode';

    public const string TARIFF_CODE = 'Tariff Code';

    public const string CATEGORY = 'Category';

    public const string SUB_CATEGORY = 'Sub Category';

    public const string COUNTRY = 'Country of Origin';

    public const string WEB_GROUP = 'Web Group';

    public const string WEB_GROUP_DESCRIPTION = 'Web Group Description';

    public const string WEB_DESCRIPTION = 'Web Description';

    public const string HTML_SALES_TEXT = 'HTML Sales Text';

    public const string COLOUR = 'Colour';

    public const string SIZE = 'Size';

    public const string DISCONTINUING = 'Discontinuing';

    // The key that carries the stock and price list row.
    public const string STOCK = 'Stock';

    // Stock and price list (CSV).
    public const string STOCK_QTY = 'QTY';

    public const string STOCK_UOM = 'Uom';

    public const string STOCK_PRICE = 'Price';

    public const string STOCK_PACK_SIZE = 'PackSize';

    public const string STOCK_BARCODE = 'Barcode';

    public const string STOCK_VAT_PERCENT = 'VatPercent';

    public const string STOCK_DESCRIPTION = 'Description';

    /** The data file columns the mapper reads. The rest (carton sizes, pricing group, created date...) are dropped as the file is read. */
    public const array KEPT_DATA = [
        self::ITEM, self::DESCRIPTION, self::BRAND, self::IMAGE, self::EXTRA_IMAGES, self::WEIGHT, self::UOM_UNIT, self::PRICE,
        self::TAX_RATE, self::PACK_SIZE, self::SALES_TEXT, self::BARCODE, self::TARIFF_CODE, self::CATEGORY, self::SUB_CATEGORY,
        self::COUNTRY, self::WEB_GROUP, self::WEB_GROUP_DESCRIPTION, self::WEB_DESCRIPTION, self::HTML_SALES_TEXT, self::COLOUR,
        self::SIZE, self::DISCONTINUING,
    ];

    /** The stock and price list columns the mapper reads. */
    public const array KEPT_STOCK = [
        self::STOCK_QTY, self::STOCK_UOM, self::STOCK_PRICE, self::STOCK_PACK_SIZE, self::STOCK_BARCODE, self::STOCK_VAT_PERCENT,
        self::STOCK_DESCRIPTION,
    ];

    /** Columns a data file must have, or the run is aborted by the source. */
    public const array REQUIRED_DATA = [
        self::ITEM, self::DESCRIPTION, self::BRAND, self::IMAGE, self::PRICE, self::TAX_RATE, self::UOM_UNIT, self::PACK_SIZE,
        self::CATEGORY, self::SUB_CATEGORY, self::WEB_GROUP, self::WEB_GROUP_DESCRIPTION, self::COLOUR, self::SIZE,
    ];

    /** Columns a stock and price list must have. `VatPercent` is not one: Beeswift has sent the list without it (BeeswiftMapper::vatBasisPoints()). */
    public const array REQUIRED_STOCK = ['SKU', 'QTY', 'Uom', 'Price', 'PackSize', 'Curr', 'Description', 'Barcode', 'VatRate'];
}
