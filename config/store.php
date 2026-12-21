<?php

declare(strict_types=1);

/*
 * Who the store is, for the header, the footer and the UK trading disclosure.
 * The address, phone number and email are fixed here, not in .env. The other
 * values come from .env and read "TBC" until they are known.
 */
return [
    'name' => env('STORE_NAME', 'TBC'),
    'legal_name' => env('STORE_LEGAL_NAME', 'TBC'),
    'company_number' => env('STORE_COMPANY_NUMBER', 'TBC'),
    'registered_office' => env('STORE_REGISTERED_OFFICE', 'TBC'),

    // The address customers see in the footer and on the Contact page. It may differ
    // from the registered office, which only appears in the trading disclosure.
    'address' => '7 Lynnwood Court, Priestlands Place, Lymington, Hampshire, SO41 9GA',
    'vat_number' => env('STORE_VAT_NUMBER', 'TBC'),
    'phone' => '+44 7557 687679',
    'email' => 'info@frontlinesafetygear.com',

    // Contact page enquiries go to the same people as a new order (order_notification_emails, below). This
    // address is only the fallback while that list is empty: the store email, unless STORE_ENQUIRY_EMAIL is set.
    'enquiry_email' => env('STORE_ENQUIRY_EMAIL') ?: 'info@frontlinesafetygear.com',

    // The online survey behind the PPE Health Check band on the home page. Fixed here, with no environment variable, like the
    // address and phone number: it is a public link, not a secret.
    'ppe_health_check_url' => 'https://scorecard.frontlinesafetygear.com/',

    // Who is emailed when a customer places an order: addresses separated by commas, in .env
    // (STORE_ORDER_NOTIFICATION_EMAILS). Empty by default, so nothing is sent until it is set.
    // App\Domain\Orders\NotifyStaffOfNewOrder, docs/cart.md.
    'order_notification_emails' => env('STORE_ORDER_NOTIFICATION_EMAILS', ''),

    // Who the invoice comes from, printed at the top left and in the footer of every invoice
    // (docs/accounts.md, Invoices). Fixed here, with no environment variable: it never changes. The
    // registered office line is worded as the client gave it.
    'invoice' => [
        'name' => 'Frontline Holdings Ltd',
        'trading_as' => 'Frontline Footwear Ltd',
        'address' => '7 Lynnwood Court, Priestlands Place, Lymington, SO41 9GA',
        'vat_number' => '377 3202 94',
        'email' => 'accounts@frontlinesafetygear.com',
        'website' => 'www.frontlinesafetygear.com',
        'company_number' => '13184904',
        'registered_office' => 'Attention: Frontline Footwear Ltd, 7 Lynnwood Court, Priestlands Place, Lymington, SO41 9GA',
    ],

    // The bank account customers pay 30 day account invoices into. Printed on an unpaid account invoice
    // and its payment advice slip (docs/accounts.md, Invoices). Fixed here, with no environment variable,
    // like the address, phone and email: it never changes. Taken from the client's sample invoice.
    'bank' => [
        'account_name' => 'Frontline Holdings Limited',
        'bank_name' => 'Wise Bank',
        'sort_code' => '23-08-01',
        'account_number' => '63606297',
        'iban' => 'GB90 TRWI 2308 0163 6062 97',
        'address' => '56 Shoreditch High Street, London, E1 6JJ, United Kingdom',
    ],

    // Delivery: a flat charge, free once the goods come to MORE than the free-over amount (exactly that
    // amount still pays). Pence, ex VAT, goods before discounts. The rule itself is
    // App\Domain\Cart\Delivery\DeliveryPolicy, which also words the note customers see.
    'delivery' => [
        'free_over' => 50_000, // GBP 500.00
        'charge' => 3_000,     // GBP 30.00
    ],

    // Returns, in days: how long after delivery a customer can return goods they do not want
    // (window_days), how soon they must report goods that arrive damaged, wrong or short
    // (report_days), and how long a refund takes once we have checked the return (refund_days).
    // Written from general good practice, not from the client: confirm with them before launch
    // (docs/launch-checklist.md). The Returns and Refunds page reads these, so it follows a change.
    'returns' => [
        'window_days' => 30,
        'report_days' => 3,
        'refund_days' => 14,
    ],

    // Where each product can be delivered, by the vendor code at the start of its variants' SKUs
    // ({VENDOR_CODE}-{vendor_sku}, docs/data-contract.md). Safety Jogger, Beeswift and Portwest deliver in the UK and the EU,
    // Footsure and Blackrock in the UK only. A vendor not listed, or a SKU with no vendor code, is UK only: the safe default.
    // Read by App\Domain\Catalogue\Markets\ShipsTo (docs/cart.md, Where products ship).
    'markets' => [
        'vendors' => [
            'SJ' => ['uk', 'eu'],
            'BS' => ['uk', 'eu'],
            'FS' => ['uk'],
            // Blackrock: UK only (Rodo's decision for this import).
            'BR' => ['uk'],
            // Portwest: the UK and the EU, like Safety Jogger and Beeswift.
            'PW' => ['uk', 'eu'],
        ],
        'default' => ['uk'],
    ],

    // Delivery to EU countries. Off: the store delivers to the UK only, as it always has, and nothing about markets
    // is shown anywhere. The products' markets are recorded and indexed either way. EU delivery itself (a delivery
    // country at checkout, VAT and delivery charges by destination) is not built; this switch is for it.
    'eu_delivery' => filter_var(env('STORE_EU_DELIVERY', false), FILTER_VALIDATE_BOOL),

    // Whether a new customer must verify their email address before using My Account.
    // Defaults to true. Set STORE_REQUIRE_EMAIL_VERIFICATION=false on a server that has no
    // working mailer yet (app:preflight fails when this is on and MAIL_MAILER is log or array).
    'require_email_verification' => filter_var(env('STORE_REQUIRE_EMAIL_VERIFICATION', true), FILTER_VALIDATE_BOOL),

    // Whether a category, brand or industry listing opened without a search shows its products in a random order
    // (a new order each visit, the same while the visitor pages and filters) instead of the index order, which
    // lists one brand's products together. Set STORE_LISTING_SHUFFLE=false to go back to the index order. The
    // test suite turns it off (phpunit.xml) so listing tests see a fixed order.
    'listing_shuffle' => filter_var(env('STORE_LISTING_SHUFFLE', true), FILTER_VALIDATE_BOOL),
];
