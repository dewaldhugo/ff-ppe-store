<?php

declare(strict_types=1);

namespace App\Domain\VendorSync\Blackrock;

/**
 * The column names of the two Blackrock files, and the shape of one source row.
 *
 * Rodo (the brand's owner) supplies the range as two files, joined on the item number: the customer price list (Excel, sheet
 * `Rodo Price List`, one row per SKU under section rows that name the category, every Rodo brand in one sheet) and the stock
 * report (CSV, one row per SKU with its available stock). Only the Blackrock brand is in scope.
 *
 * A source record is one product: the price list rows that share a product name (and packaging). Its payload is
 *
 *     ['stem' => 'Carson Composite Trainer', 'packaging' => null, 'sharedName' => false, 'sections' => ['Composite (metal-free) Safety Footwear'],
 *      'rows' => [ ['item' => 'CF1008', 'description' => 'Carson Composite Trainer - Size 08 (Euro 42)', 'barcode' => '5019200283781',
 *                   'multiple' => '1', 'price' => '23.05', 'section' => '...', 'colour' => null, 'leg' => null, 'size' => '08 (Euro 42)',
 *                   'uk' => '08', 'eu' => '42', 'unparsed' => [], 'stock' => ['qty' => '1222', 'due' => 'Mid Dec', 'category' => 'Footwear'] or null], ... ]]
 *
 * `sharedName` is true when another product has the same stem (the same item packed another way). `page` is the product's website page
 * from the snapshot (BlackrockPage), found by BlackrockPageMatcher; `pageBy` says how (`code`, `name`, `override`) and `pageIssue` why a page
 * was not trusted. Everything else is a string, as it was read.
 */
final class BlackrockColumns
{
    // Price list (Excel).
    public const string PRICE_LIST_SHEET = 'Rodo Price List';

    public const string DESCRIPTION = 'Description';

    public const string CODE = 'Product code';

    public const string BRAND = 'Brand';

    public const string BARCODE = 'Barcode';

    public const string MULTIPLE = 'Purchase multiple';

    public const string PRICE = 'Price';

    /** The value of the `Brand` column this vendor imports. Case is ignored. */
    public const string BRAND_NAME = 'Blackrock';

    /** @var list<string> */
    public const array REQUIRED_PRICE_LIST = [self::DESCRIPTION, self::CODE, self::BRAND, self::BARCODE, self::MULTIPLE, self::PRICE];

    // Stock report (CSV).
    public const string ITEM = 'Item No.';

    public const string STOCK_DESCRIPTION = 'Description';

    public const string STOCK_BARCODE = 'Barcode';

    public const string CATEGORY = 'Item Category';

    public const string QUANTITY = 'Available Stock';

    public const string DUE = 'Next Est Due Date';

    /** @var list<string> */
    public const array REQUIRED_STOCK = [self::ITEM, self::STOCK_DESCRIPTION, self::STOCK_BARCODE, self::CATEGORY, self::QUANTITY, self::DUE];

    /** The stock report carries every Rodo brand: a Blackrock row names the brand in its description. */
    public const string STOCK_BRAND_MARKER = 'blackrock';

    // Why a stock report row makes no product (RawRecord::$outOfScope).
    public const string NOT_PRICED = 'not_priced';

    public const string REPACK = 'repack_of_priced';
}
