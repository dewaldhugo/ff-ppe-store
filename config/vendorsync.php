<?php

declare(strict_types=1);

/*
 * Vendor ingestion (VendorSync). Owned by the ingestion module.
 *
 * Secrets come from the environment only and have no defaults here.
 */
// Beeswift's Workwear sub categories: each is filed by what the garment is. The other clothing categories (High Visibility,
// Weather Proof, ARC Flash, Fire Retardant) are leaves of their own.
$beeswiftApparel = [
    'Trousers' => 'trousers-shorts',
    'Shorts' => 'trousers-shorts',
    'Jackets' => 'jackets-fleeces',
    'Bodywarmers' => 'jackets-fleeces',
    'Bomber Jackets' => 'jackets-fleeces',
    'Fleeces' => 'jackets-fleeces',
    'Warehouse Coats' => 'jackets-fleeces',
    'Waistcoats / Vests' => 'jackets-fleeces',
    'Vests' => 'jackets-fleeces',
    'Jerkins' => 'jackets-fleeces',
    'Tabards' => 'jackets-fleeces',
    'Freezer Wear' => 'jackets-fleeces',
    'Polo Shirts' => 'tshirts-polos-shirts',
    'Tee Shirts' => 'tshirts-polos-shirts',
    'T-Shirts' => 'tshirts-polos-shirts',
    'Shirts' => 'tshirts-polos-shirts',
    'Sweatshirts' => 'sweatshirts-hoodies',
    'Coveralls / Boilersuits' => 'coveralls',
    'Coveralls' => 'coveralls',
    'Boilersuits' => 'coveralls',
    'Suits' => 'coveralls',
    'Bib & Braces' => 'coveralls',
    'Bibs' => 'coveralls',
    'Thermals' => 'base-layers',
    'Hats' => 'hats-beanies-scarves',
    'Balaclavas' => 'hats-beanies-scarves',
    'Aprons' => 'other-ppe',
    'Knee Pads' => 'other-ppe',
    'Harnesses & Lanyards' => 'fall-protection',
];

return [

    // The schedule only registers when this is true, so a developer machine
    // never polls the production API on its own.
    'schedule_enabled' => (bool) env('VENDORSYNC_SCHEDULE_ENABLED', false),

    // Failed, aborted and stale runs are mailed here and logged as errors.
    'alert_email' => env('VENDORSYNC_ALERT_EMAIL'),

    // Local only: DatabaseSeeder imports tests/Fixtures/VendorSync through
    // the real pipeline instead of running the fixture seeder.
    'seed_from_fixtures' => (bool) env('VENDORSYNC_SEED_FROM_FIXTURES', false),

    // Listing price ex VAT = vendor cost x markup, rounded to the penny.
    // This is the default markup (VENDORSYNC_MARKUP), used for every vendor
    // that has none set in the admin (Sales, Vendor markups, the
    // `vendor_markups` table), which wins. A decimal string from 1.0 to 5,
    // never a float. Anything else stops the run when the mapper is resolved.
    'markup' => env('VENDORSYNC_MARKUP', '1.5'),

    // Price-change guard. When a variant's new vendor COST differs from its
    // stored cost by more than this percentage in one run, cost, price and
    // compare price are all kept and the change is held for review (listed
    // in the run report and the alert). Exactly this percentage passes.
    // 0 switches the guard off. A markup change never triggers it.
    'price_change_guard_percent' => (int) env('VENDORSYNC_PRICE_CHANGE_GUARD_PERCENT', 40),

    // Abort a catalogue run that sees fewer than this share of the products
    // seen by the previous successful run.
    'safety_threshold_percent' => 70,

    // Consecutive successful full runs a product may be absent from before
    // it is drafted.
    'discontinue_after_missed_runs' => 2,

    'messages_cap' => 200,

    // Products sent to the search index at a time at the end of a catalogue
    // run. A chunk that fails is reported and the run goes on; after three
    // failed chunks in a row the rest are not attempted (docs/vendorsync.md).
    'reindex_chunk' => 100,

    // Queue image jobs after a real catalogue run. `--without-images` turns
    // this off for one run; the command then prints the images command to run later.
    'queue_images' => (bool) env('VENDORSYNC_QUEUE_IMAGES', true),

    // Seconds a run holds its vendor and type lock. It must exceed the longest
    // expected run with margin (at least two hours); a run releases it when it ends.
    'lock_seconds' => 4 * 3600,

    'reports_path' => storage_path('app/vendorsync/reports'),

    'vendors' => [
        'SJ' => [
            'name' => 'Safety Jogger',
            // Null uses the markup set in the admin, else the default `markup` above.
            'markup' => null,
            'stock_buffer' => 0,
            // The 15 minute stock feed is fresher than the catalogue.
            'stock_authority' => 'feed',
        ],
        'FS' => [
            'name' => 'Footsure',
            'markup' => null,
            'stock_buffer' => 1,
            'stock_authority' => 'catalogue',
        ],
        'BS' => [
            'name' => 'Beeswift',
            'markup' => null,
            'stock_buffer' => 1,
            // Stock comes with the price list that the catalogue run reads.
            'stock_authority' => 'catalogue',
        ],
        'ST' => [
            'name' => 'Stanley',
            'markup' => null,
            'stock_buffer' => 0,
            // The wholesale price list carries no stock figure at all (docs/vendorsync.md, Stanley): every variant gets the
            // flat placeholder quantity below, not a real feed, so the buffer is 0.
            'stock_authority' => 'placeholder',
        ],
        'BR' => [
            'name' => 'Blackrock',
            'markup' => null,
            'stock_buffer' => 1,
            // The daily stock report has its own command (`vendorsync:stock BR`, BlackrockStockFeed): it owns the quantities
            // of variants that already exist, and the catalogue run only gives a new variant its first figure.
            'stock_authority' => 'feed',
        ],
        'PW' => [
            'name' => 'Portwest',
            'markup' => null,
            'stock_buffer' => 0,
            // No stock source at all: the mapper gives each variant a stable quantity from 40 to 100 (`portwest` below).
            'stock_authority' => 'placeholder',
        ],
    ],

    // The feature codes of the data contract. Anything else is dropped and
    // reported, never invented.
    'features' => [
        'SRA', 'SRB', 'SRC', 'SR', 'ESD', 'CI', 'HI', 'HRO', 'WR', 'FO', 'M', 'AN', 'E', 'A', 'P', 'LG', 'SC', 'WRU', 'METAL_FREE',
    ],

    // EU to UK size charts by vendor code. Safety Jogger's published chart,
    // identical for men and women. Never guess a missing conversion.
    'size_charts' => [
        'SJ' => [
            '35' => '3', '36' => '3.5', '37' => '4', '38' => '5', '39' => '6', '40' => '6.5', '41' => '7',
            '42' => '8', '43' => '9', '44' => '10', '45' => '10.5', '46' => '11', '47' => '12', '48' => '13',
            '49' => '13.5', '50' => '14',
            '35/36' => '3/3.5', '37/38' => '4/5', '39/40' => '6/6.5', '41/42' => '7/8', '43/44' => '9/10',
            '45/46' => '10.5/11', '47/48' => '12/13', '49/50' => '13.5/14',
        ],
        // Portwest's own footwear chart (the size chart linked from its product pages, UK men's sizes). It differs from Safety
        // Jogger's at EU 36 (UK 3, not 3.5) and EU 49 (UK 14, not 13.5), so it is not shared.
        'PW' => [
            '34' => '1', '35' => '2', '36' => '3', '37' => '4', '38' => '5', '39' => '6', '40' => '6.5', '41' => '7',
            '42' => '8', '43' => '9', '44' => '10', '45' => '10.5', '46' => '11', '47' => '12', '48' => '13',
            '49' => '14', '50' => '15', '51' => '16', '52' => '17',
        ],
    ],

    'safety_jogger' => [
        'base_url' => env('VENDORSYNC_SJ_BASE_URL'),
        'username' => env('VENDORSYNC_SJ_USERNAME'),
        'password' => env('VENDORSYNC_SJ_PASSWORD'),
        // Used instead of the password when set.
        'token' => env('VENDORSYNC_SJ_TOKEN'),
        'validity_days' => 30,
        'language' => 'en',
        'timeout' => 30,
        'requests_per_second' => 2,
        'retries' => 3,

        // The vendor's answers are not stable: the same account has returned
        // EUR prices for different products on different runs, and a product
        // detail has answered "an unexpected response". A product whose
        // response is not usable is fetched again, at most `refetches` more
        // times (never more than 2). The first re-fetch waits the first delay,
        // the second the second one (seconds). The first fully GBP response is
        // used; a product that never gets one keeps its stored GBP price
        // (docs/vendorsync.md, Currency instability).
        'refetches' => 2,
        'refetch_delay_seconds' => (int) env('VENDORSYNC_SJ_REFETCH_DELAY', 2),
        'refetch_second_delay_seconds' => (int) env('VENDORSYNC_SJ_REFETCH_DELAY_SECOND', 10),

        // Catalogue scope: article type in this list. `shoes` additionally
        // needs an EN ISO 20345 or EN ISO 20347 norm (SafetyJoggerScope);
        // every other listed type is in scope on its own. Anything not
        // listed here is out of scope.
        'article_types' => ['shoes', 'workwear', 'gloves', 'head_protection', 'fall_protection', 'overshoes', 'accessories'],
        'excluded_brands' => [],

        // RRP includes VAT at this rate whatever the tax class (basis points).
        'rrp_vat_basis_points' => 2000,

        // zero-protective only for these models with an EN ISO 20345 norm.
        // `low_boot` stays standard-rated until the accountant confirms.
        'boot_models' => ['high_boot', 'high'],

        // model name => contract `cut`.
        'cut_map' => [
            'low' => 'Low',
            'clog' => 'Low',
            'sandal' => 'Low',
            'pump' => 'Low',
            'low_boot' => 'Mid',
            'high' => 'High',
            'high_boot' => 'High',
        ],

        // Benefit name => contract feature code.
        'benefit_map' => [
            'NOMETAL' => 'METAL_FREE',
        ],

        // Norm family => article type => model => collection handle.
        // "safety" means an EN ISO 20345 norm, "occupational" EN ISO 20347
        // only. "*" matches any model. Shoes only: SafetyJoggerScope.
        'categories' => [
            'safety' => [
                'shoes' => [
                    'low' => 'safety-shoes',
                    'sandal' => 'safety-shoes',
                    'clog' => 'safety-shoes',
                    'low_boot' => 'safety-boots',
                    'high' => 'safety-boots',
                    'high_boot' => 'safety-boots',
                ],
            ],
            'occupational' => [
                'shoes' => [
                    '*' => 'occupational-footwear',
                ],
            ],
        ],

        // workwear_product_category code => collection handle. An unknown
        // code drafts the product (unmapped_category), as an unmapped
        // Footsure Group Class does.
        'workwear_categories' => [
            'work_trousers' => 'trousers-shorts',
            'jacket' => 'jackets-fleeces',
            'sweater' => 'sweatshirts-hoodies',
            'tshirt_polo' => 'tshirts-polos-shirts',
            'socks' => 'socks',
            'thermal_base_layer' => 'base-layers',
            'accessories' => 'other-accessories',
        ],

        // headprotection_product_subcategory code => collection handle.
        'head_protection_categories' => [
            'hard_hats' => 'hard-hats-helmets',
            'spectacles' => 'eye-face-protection',
            'goggles' => 'eye-face-protection',
            'visors' => 'eye-face-protection',
            'earplugs' => 'hearing-protection',
            'earmuffs' => 'hearing-protection',
            'filtering' => 'respiratory-protection',
        ],

        // Article types with exactly one destination collection.
        'simple_categories' => [
            'gloves' => 'gloves',
            'fall_protection' => 'fall-protection',
            'overshoes' => 'overshoes',
        ],

        // Local seeding only: where FixtureSource reads its JSON from.
        'fixtures_path' => base_path('tests/Fixtures/VendorSync/SafetyJogger'),
    ],

    'footsure' => [
        'incoming_path' => env('VENDORSYNC_FS_INCOMING_PATH', storage_path('app/vendorsync/footsure/incoming')),
        'archive_path' => env('VENDORSYNC_FS_ARCHIVE_PATH', storage_path('app/vendorsync/footsure/archive')),
        'archive_days' => 30,
        'max_age_hours' => 36,

        // The export's File_Create_Date format. The real feed is month/day/year
        // (11/15/2026 06:05:26). Read as day/month/year it parses without error
        // as a date in the future, so the staleness rule could never fire.
        'file_date_format' => 'm/d/Y H:i:s',

        // A file created further ahead than this is unreadable, not fresh.
        'max_future_minutes' => 60,

        // Case-insensitive, matching any brand that starts with an entry.
        // Safety Jogger products come directly from the Safety Jogger API. The other brands are fashion and lifestyle brands the store
        // does not sell: they were removed with `catalogue:remove-brands` and are kept out of the import here.
        'excluded_brands' => [
            'Safety Jogger',
            'All Saints', 'Bearpaw', 'Boudavida', 'Castore', 'Columbia', 'Divaz', 'Dune', 'Florence By Mills', 'Herschel Bags', 'Juicy Couture',
            'Karen Millen', 'Sperry', 'Ted Baker',
        ],

        // Vendor brand => customer-facing brand. Null means no brand.
        'brand_map' => [
            'Miscellaneous Other' => null,
        ],

        // Group Class => collection handle. An unmapped value drafts the
        // product and is reported. Every leaf here can hold either vendor's
        // products: a footwear leaf (CategoryTree::isFootwear()) gets the
        // footwear variant treatment regardless of which vendor supplies it,
        // and FootsureMapper's safety-rating check can still move a product
        // between the safety-footwear and non-safety-footwear leaves below
        // (a certified product filed under a non-safety Group Class, or an
        // uncertified one filed under a safety Group Class).
        'categories' => [
            'Boots Safety' => 'safety-boots',
            'Goodyear Welted Safety' => 'safety-boots',
            'Waterproof Safety Footwear' => 'safety-boots',
            'Ladies Safety Boots' => 'safety-boots',
            'Hiker Safety Footwear' => 'safety-boots',
            'Dealers Safety' => 'safety-boots',
            'Riggers Safety' => 'safety-boots',
            'Shoes- Safety' => 'safety-shoes',
            'Ladies Safety Shoes' => 'safety-shoes',
            'Trainers Safety' => 'safety-trainers',
            'Ladies Safety Trainers' => 'safety-trainers',
            'Safety Wellingtons' => 'safety-wellingtons',
            'Mens Occupational Footwear' => 'occupational-footwear',
            'Ladies Occupational Footwear' => 'occupational-footwear',
            'Unisex Occupational Footwear' => 'occupational-footwear',
            'Metal Free Safety Footwear' => 'metal-free-metatarsal',
            'Metatarsal Safety Footwear' => 'metal-free-metatarsal',
            // Slippers, plimsolls and the summer shoes and sandals Group Classes are deliberately not mapped:
            // those categories are retired (CategoryTree::RETIRED), so such a product is drafted as unmapped_category.
            'Plain Rubber Wellingtons' => 'wellingtons',
            'Plain PVC Wellingtons' => 'wellingtons',
            'Plain PU Wellingtons' => 'wellingtons',
            'Childrens Wellingtons' => 'wellingtons',
            'Patterned Wellingtons' => 'wellingtons',
            'Textile/Weather Wellingtons' => 'wellingtons',
            'ThermalWellingtons' => 'wellingtons',
            'Waders' => 'wellingtons',
            'Garden Shoes' => 'wellingtons',
            'Mens Hiking Boots' => 'hiking-outdoor',
            'Ladies Hiking Boots' => 'hiking-outdoor',
            'Mens Hiking Shoes' => 'hiking-outdoor',
            'Ladies Hiking Shoes' => 'hiking-outdoor',
            'Childrens Hiking Shoes' => 'hiking-outdoor',
            'Childrens Hiking Boots' => 'hiking-outdoor',
            'Mens Trail' => 'hiking-outdoor',
            'Ladies Trail' => 'hiking-outdoor',
            'Mens Boots' => 'boots',
            'Mens Classic Boots' => 'boots',
            'Mens Formal Boots' => 'boots',
            'Ladies Ankle Boots' => 'boots',
            'Ladies Long Boots' => 'boots',
            'Ladies Mid Boot' => 'boots',
            'Boys Boots' => 'boots',
            'Girls Boots' => 'boots',
            'Mens Classic Lace Shoes' => 'casual-footwear',
            'Mens Classic Slip On Shoes' => 'casual-footwear',
            'Mens Classic Touch Fastening Shoes' => 'casual-footwear',
            'Mens Formal Slip On Shoes' => 'casual-footwear',
            'Mens Formal Lace Ups' => 'casual-footwear',
            'Lace Ladies Shoes' => 'casual-footwear',
            'Slip On Ladies Shoes' => 'casual-footwear',
            'Court Ladies Shoes' => 'casual-footwear',
            'Touch Fastening Ladies Shoes' => 'casual-footwear',
            'Ladies Heels' => 'casual-footwear',
            'Riva Ballerinas' => 'casual-footwear',
            'Ballerinas' => 'casual-footwear',
            'Adult Clogs' => 'casual-footwear',
            'Ladies Clogs' => 'casual-footwear',
            'Mens Clogs' => 'casual-footwear',
            'Unisex Clogs' => 'casual-footwear',
            'Childrens Clogs' => 'casual-footwear',
            'Boys BTS' => 'casual-footwear',
            'Girls BTS' => 'casual-footwear',
            'Boys BTS FLFR' => 'casual-footwear',
            'Girls BTS FLFR' => 'casual-footwear',
            'Unisex BTS' => 'casual-footwear',
            'Mens Sports' => 'sports-trainers',
            'Ladies Sports' => 'sports-trainers',
            'Unisex Sports' => 'sports-trainers',
            'Boys Trainers' => 'sports-trainers',
            'Girls Trainers' => 'sports-trainers',
            'Football/Rugby Boots' => 'sports-trainers',
            'Golf Shoes' => 'sports-trainers',
            'Jackets' => 'jackets-fleeces',
            'Fleeces' => 'jackets-fleeces',
            'Body Warmers' => 'jackets-fleeces',
            'Trousers' => 'trousers-shorts',
            'Shorts' => 'trousers-shorts',
            'Tee Shirts' => 'tshirts-polos-shirts',
            'Polo Shirts' => 'tshirts-polos-shirts',
            'Shirts' => 'tshirts-polos-shirts',
            'Long Sleeve Shirts' => 'tshirts-polos-shirts',
            'Short Sleeve Shirts' => 'tshirts-polos-shirts',
            'Sweat Shirts' => 'sweatshirts-hoodies',
            'Hoodies' => 'sweatshirts-hoodies',
            'Joggers' => 'activewear-loungewear',
            'Leggings' => 'activewear-loungewear',
            'Bras' => 'activewear-loungewear',
            'Skirts & Dresses' => 'activewear-loungewear',
            'Loungewear' => 'activewear-loungewear',
            'Base Layer' => 'base-layers',
            'Boiler suit/Coverall' => 'coveralls',
            'Socks' => 'socks',
            'Headwear' => 'hats-beanies-scarves',
            'Beanies' => 'hats-beanies-scarves',
            'Hats' => 'hats-beanies-scarves',
            'Scarves' => 'hats-beanies-scarves',
            'Sunglasses Ladies' => 'sunglasses',
            'Sunglasses Mens' => 'sunglasses',
            'Back Packs' => 'bags-wallets',
            'Brief/Shoulder Bags' => 'bags-wallets',
            'Hand Bags' => 'bags-wallets',
            'Holdalls' => 'bags-wallets',
            'Shoe/Gym Bags' => 'bags-wallets',
            'Wallets' => 'bags-wallets',
            'BTS Accessories' => 'bags-wallets',
            'Insoles' => 'insoles-laces-shoe-care',
            'Laces' => 'insoles-laces-shoe-care',
            'Polishes/Cleaners' => 'insoles-laces-shoe-care',
            'Trees/Brushes/Horns' => 'insoles-laces-shoe-care',
            'Accessories' => 'other-accessories',
            'Miscellaneous Other' => 'other-accessories',
            'Gloves' => 'gloves',
            'Eyewear' => 'eye-face-protection',
            'PPE' => 'other-ppe',
        ],

        'gender_map' => [
            'Male' => 'Men',
            'Female' => 'Women',
            'Unisex' => 'Unisex',
        ],

        // Country name => ISO 3166-1 alpha-2. Unknown names are reported.
        'countries' => [
            'China' => 'CN',
            'Spain' => 'ES',
            'India' => 'IN',
            'Poland' => 'PL',
            'Portugal' => 'PT',
            'Italy' => 'IT',
            'Vietnam' => 'VN',
            'United Kingdom' => 'GB',
            'Indonesia' => 'ID',
            'Bangladesh' => 'BD',
            'Thailand' => 'TH',
            'Romania' => 'RO',
            'Turkey' => 'TR',
            'Pakistan' => 'PK',
            'Cambodia' => 'KH',
            'France' => 'FR',
        ],

        // Rows without real measurements carry these placeholders. They are
        // stored as null.
        'placeholder_measurements' => [
            'weight' => '999',
            'length' => '333',
            'width' => '222',
            'height' => '111',
        ],

        // Local seeding only.
        'fixture_file' => base_path('tests/Fixtures/VendorSync/Footsure/footsure.csv'),
    ],

    // Beeswift (BS). Two files describe the range: the stock and price list (CSV) and the product data file (Excel), joined
    // on the SKU. How they reach the server is not decided yet; the mapper reads rows (docs/vendorsync.md, Beeswift).
    'beeswift' => [
        // Where the two files are read from: the newest .csv (stock and price list) and the newest .xlsx (product data file).
        // The files stay where they are after a run; whatever puts them here replaces them.
        'incoming_path' => env('VENDORSYNC_BS_INCOMING_PATH', storage_path('app/vendorsync/beeswift/incoming')),

        // A file whose modified time is older than this many hours aborts the run. 0 switches the check off (the default,
        // because a copied file's time says nothing until the step that fetches the files sets it).
        'max_age_hours' => (int) env('VENDORSYNC_BS_MAX_AGE_HOURS', 0),

        // A file dated further ahead than this is unreadable, not fresh.
        'max_future_minutes' => 60,

        // Relative image paths in the data file (`Extra\SFTGRABL_1.jpg`) are served under this folder, with `/` for `\`.
        'images_base' => 'https://www.beeswiftonline.com/Images/',

        // Category => Sub Category => collection handle. `*` is the fallback for a sub category not listed. A sub category
        // set to null is deliberately unmapped (its category is retired): the product is drafted `unmapped_category`. A
        // category with no entry at all is unmapped too. Everything lands in a leaf of the contract's tree, which has leaves
        // for Beeswift's own groupings (high visibility, weather proof, flame retardant and ARC flash, first aid, signs, knives,
        // hygiene and spill control).
        'categories' => [
            'Workwear' => $beeswiftApparel,
            'High Visibility' => ['*' => 'high-visibility'],
            'Weather Proof' => ['*' => 'waterproof-weather-protection'],
            'ARC Flash' => ['Harnesses & Lanyards' => 'fall-protection', '*' => 'flame-retardant-arc-flash'],
            'Fire Retardant' => ['*' => 'flame-retardant-arc-flash'],
            'Footwear' => [
                'Safety Boots' => 'safety-boots',
                'Rigger Boots' => 'safety-boots',
                'Safety Shoes' => 'safety-shoes',
                'Safety Trainers' => 'safety-trainers',
                // Safety wellingtons are told from plain ones by their own wording (BeeswiftMapper::isSafetyWording()).
                'Wellingtons' => ['safety' => 'safety-wellingtons', 'plain' => 'wellingtons'],
                // Slippers are a retired category (CategoryTree::RETIRED).
                'Safety Slippers' => null,
                'Socks' => 'socks',
                'Accessories' => 'insoles-laces-shoe-care',
            ],
            'Gloves' => ['*' => 'gloves'],
            'Head & Face' => [
                'Head Protection' => 'hard-hats-helmets',
                'Hard Hat Liners' => 'hard-hats-helmets',
                'Eye Protection' => 'eye-face-protection',
                'Respiratory Protection' => 'respiratory-protection',
                'Powered Respiratory' => 'respiratory-protection',
                'Hearing Protection' => 'hearing-protection',
                'Eyewear Cleaning' => 'other-ppe',
                'Mask Fit Testing' => 'other-ppe',
            ],
            'Fall Arrest' => ['*' => 'fall-protection'],
            'Disposable' => [
                'Coveralls' => 'coveralls',
                'Gloves' => 'gloves',
                'Footwear' => 'overshoes',
                'Head and Face' => 'other-ppe',
                'Oversleeves' => 'other-ppe',
            ],
            'Retail Packaged' => [
                'Gloves' => 'gloves',
                'Eye Protection' => 'eye-face-protection',
                'Waistcoats / Vests' => 'jackets-fleeces',
                'Respirtory Protection' => 'respiratory-protection',
                'Respiratory Protection' => 'respiratory-protection',
                'Head Protection' => 'hard-hats-helmets',
                'Safety knives' => 'knives-cutting-tools',
                'Knee Pads' => 'other-ppe',
                'Medical Devices' => 'first-aid-medical',
            ],
            'Medical Devices' => ['*' => 'first-aid-medical'],
            'Skin Care' => ['*' => 'hygiene-skin-care-spill-control'],
            'Spill Control' => ['*' => 'hygiene-skin-care-spill-control'],
            'Janitorial' => ['*' => 'hygiene-skin-care-spill-control'],
            'Knives' => ['*' => 'knives-cutting-tools'],
            'Safety Signs' => ['*' => 'safety-signs'],
            'Accessories' => [
                'Holdalls / Bags' => 'bags-wallets',
                'Back Supports' => 'other-ppe',
                '*' => 'other-accessories',
            ],
        ],

        // The data file's `Brand` is the URL of a brand logo. Its file name without the extension, lower case, is looked up
        // here. null means no customer-facing brand (the placeholder `blank`); a name that is not listed has no brand and is
        // reported, so it can be added.
        'brand_map' => [
            '2025_bseen' => 'B-Seen',
            'bseengore-tex' => 'B-Seen',
            '2025_bdri' => 'B-Dri',
            'bdrifootwear' => 'B-Dri',
            '2025_bsafe' => 'B-Safe',
            'bsafe' => 'B-Safe',
            'bsafe-new' => 'B-Safe',
            '2025_click_workwear' => 'Click',
            '2025_click_footwear' => 'Click',
            '2025_click_handprotection' => 'Click',
            '2025_click_arcflash' => 'Click',
            '2025_click_fireretardant' => 'Click',
            '2025_click_once' => 'Click',
            'click' => 'Click',
            'clickarc' => 'Click',
            'clickmedical' => 'Click Medical',
            'jcb-workwear' => 'JCB',
            'flex' => 'Flex',
            'dunlop' => 'Dunlop',
            'envirowear' => 'Envirowear',
            'beeswift' => 'Beeswift',
            'ansell' => 'Ansell',
            'bekina' => 'Bekina',
            '3m' => '3M',
            'peltor' => 'Peltor',
            'uvex' => 'Uvex',
            'msa' => 'MSA',
            'hyd-simplynosweat' => 'Hydrowear',
            'hyd-sns-hv' => 'Hydrowear',
            'hyd-sns-miltinorm' => 'Hydrowear',
            'hyd-rs-glowid' => 'Hydrowear',
            'hyd-multiventure' => 'Hydrowear',
            'hyd-trendy-hv-stretch' => 'Hydrowear',
            'hyd-fr-ast-multi' => 'Hydrowear',
            'hyd-multicvc' => 'Hydrowear',
            'hyd-miltibodywear' => 'Hydrowear',
            'hyd-mcvc-wproof' => 'Hydrowear',
            'hydrowear' => 'Hydrowear',
            'hydrosoft' => 'Hydrowear',
            'centurion' => 'Centurion',
            'moldex' => 'Moldex',
            'pacifichandycutter' => 'Pacific Handy Cutter',
            'mechanix' => 'Mechanix Wear',
            'bolle' => 'Bollé',
            'ergodyne' => 'Ergodyne',
            'upower' => 'U-Power',
            'tyvek200' => 'DuPont',
            'tyvek500' => 'DuPont',
            'tyvek600' => 'DuPont',
            'tyvek800' => 'DuPont',
            'tychem2000' => 'DuPont',
            'tychem6000' => 'DuPont',
            'dupont_proshield_60' => 'DuPont',
            'proshield20sfr' => 'DuPont',
            'kask' => 'Kask',
            'honeywell' => 'Honeywell',
            'honeywellmiller' => 'Honeywell',
            'honeywellhowardleight' => 'Honeywell',
            'hleight' => 'Howard Leight',
            'mapa' => 'Mapa',
            'klever' => 'Klever',
            'pureflo' => 'PureFlo',
            'mecdex' => 'Mecdex',
            'climax-logo' => 'Climax',
            'glovezilla' => 'Glovezilla',
            'zoll' => 'Zoll',
            'zollaedplus' => 'Zoll',
            'gojo' => 'Gojo',
            'kratos' => 'Kratos',
            'vivest' => 'Vivest',
            'burnfree' => 'BurnFree',
            'gentex' => 'Gentex',
            'hexarmor' => 'HexArmor',
            'sioen' => 'Sioen',
            'purell' => 'Purell',
            'goretex' => 'Gore-Tex',
            'ledlenser' => 'Ledlenser',
            'blank' => null,
            // A bare folder URL: the logo is missing.
            'brands' => null,
            '' => null,
        ],

        // Sizes the vendor spells in a way GarmentSizes does not know, to the contract's short form.
        'size_aliases' => [
            'XXXL' => '3XL',
            'XXXXL' => '4XL',
            'XXXXXL' => '5XL',
            '2ZL' => '2XL',
        ],

        // Words kept in capitals when a name arrives in all capitals (it is made title case otherwise).
        'acronyms' => [
            'EN', 'ISO', 'PPE', 'PVC', 'PU', 'TPU', 'FR', 'AS', 'ARC', 'HV', 'ESD', 'FFP1', 'FFP2', 'FFP3', 'UV', 'LED', 'AED',
            'CPR', 'JCB', 'ANSI', 'CE', 'RIS', 'UK', 'EU', 'USB', 'PP', 'PE', 'PK', 'XL', 'XXL', 'S1', 'S1P', 'S2', 'S3', 'SB',
        ],
    ],

    // Blackrock (BR), the workwear brand of Rodo Ltd. Two files describe the range and are joined on the item number: the
    // customer price list (Excel, every Rodo brand in one sheet, only Blackrock is read) and the stock report (CSV). The public
    // website adds product detail later (prompts/vendorsync-blackrock.md); the files are all this source reads.
    'blackrock' => [
        // Where the two files are read from: the newest .xlsx (price list) and the newest .csv (stock report). They stay where
        // they are after a run; whatever puts them here replaces them. How they arrive is decided after the first import.
        'incoming_path' => env('VENDORSYNC_BR_INCOMING_PATH', storage_path('app/vendorsync/blackrock/incoming')),

        // A stock report whose modified time is older than this many hours aborts the run. 0 switches the check off (the
        // default, because a copied file's time says nothing until the step that delivers the files sets it). The price list
        // is not checked: it is sent when Rodo reprices, not daily.
        'max_age_hours' => (int) env('VENDORSYNC_BR_MAX_AGE_HOURS', 0),

        // A file dated further ahead than this is unreadable, not fresh.
        'max_future_minutes' => 60,

        // The website blackrockworkwear.com adds what the two files lack (description, key points, rating, features, images, the
        // specification PDF, a product video). `vendorsync:blackrock-pages` saves each product page as a JSON file in `path`; the
        // catalogue run reads those files and never the website. The sitemap lists the product pages; robots.txt is respected.
        'web' => [
            'base_url' => 'https://blackrockworkwear.com',
            'path' => env('VENDORSYNC_BR_WEB_PATH', storage_path('app/vendorsync/blackrock/web')),
            // A plain, honest name for the client, with no personal details.
            'user_agent' => 'CatalogueSync/1.0',
            // At most one request this often, in milliseconds.
            'throttle_ms' => 250,
            'timeout_seconds' => 20,
        ],

        // Rodo's own web shop (rodo.co.uk) is the second source for the products the brand website has no page for: description, key
        // points, rating, pictures and the product data sheet of each SKU. `vendorsync:blackrock-rodo` saves each SKU as a JSON file
        // in `path` from the shop's public GraphQL address (robots.txt allows it); the catalogue run reads those files and never the
        // shop. Rodo has authorised the use of its website content. The brand website's page always wins where there is one.
        'rodo' => [
            'base_url' => 'https://rodo.co.uk',
            'api_url' => 'https://rodo.co.uk/api/graph',
            'path' => env('VENDORSYNC_BR_RODO_PATH', storage_path('app/vendorsync/blackrock/rodo')),
            'user_agent' => 'CatalogueSync/1.0',
            // SKUs per request (the shop answers 100 in well under a second), and at most one request this often, in milliseconds.
            'batch_size' => 100,
            'throttle_ms' => 500,
            'timeout_seconds' => 30,
            // Pictures taken from the one SKU chosen for each colour.
            'max_images_per_colour' => 8,

            // The shop has no feature labels, so a footwear product's key points are read for the same labels a brand page lists
            // (label => pattern), and they then go the way a page's labels go (`feature_labels`, `pictogram_labels`). The bullets only,
            // never the description (it says things like "not waterproof"). A label is added when a bullet states it.
            'feature_words' => [
                'Toe Cap' => '/\btoe ?cap\b/i',
                'Protective Midsole' => '/\bprotective midsole\b/i',
                'Fuel Oil Resistant' => '/fuel oil resistant|oil (?:and|&) fuel resistant/i',
                'Slip Resistant' => '/anti-?slip|non-?slip|slip[- ]resistan/i',
                'Energy Absorbing Heel' => '/energy absorbing heel/i',
                'Metal Free' => '/metal[- ]?free|non-?metallic/i',
                'Anti-static' => '/anti-?static/i',
                'Waterproof' => '/\bwaterproof\b/i',
                'Water Resistant' => '/water[- ]resistant/i',
                'HRO Sole' => '/heat resistant|\bHRO\b/i',
                'ESD' => '/\bESD\b|electrostatic dissipative/i',
            ],
        ],

        // Product external ID => page slug, to pair a product with a page the product codes and names cannot (or `false` to keep
        // a product from being paired). Empty until a run shows a product that needs it (the run report lists the pages it did not trust).
        'page_overrides' => [],

        // Feature labels on a product page => contract feature codes (docs/data-contract.md). Footwear only. `Slip Resistant` is left
        // out when the rating line already says SRA, SRB or SRC. A label that is not here, nor in `structural_labels` or
        // `ignored_labels`, becomes a key point and is reported.
        'feature_labels' => [
            'Slip Resistant' => 'SR',
            'Fuel Oil Resistant' => 'FO',
            'Energy Absorbing Heel' => 'E',
            'Metal Free' => 'METAL_FREE',
            'Anti-static' => 'A',
            'Water Resistant' => 'WRU',
            'Waterproof' => 'WR',
            'HRO Sole' => 'HRO',
            'ESD' => 'ESD',
        ],

        // Labels that describe a part rather than a feature: the toe cap and the midsole are read from the wording instead.
        'structural_labels' => ['Toe Cap', 'Protective Midsole'],

        // Labels that say nothing about the product (the site's own tag for how a lot is packed).
        'ignored_labels' => ['Retail Packaged'],

        // Feature label => the pictogram icon that shows it in the product page's Features grid, the same grid Safety Jogger's
        // products have (files in public/images/pictograms, one name each; a test checks every file exists). The label's own
        // wording is the caption. A label with no icon here is not shown as a pictogram: it still gives a feature code where
        // `feature_labels` maps it, and otherwise a key point, so none is lost. Water Resistant has no icon on purpose: the only
        // water icon in the set is the WPA test (water penetration and absorption), which is a different claim from a water
        // resistant upper.
        'pictogram_labels' => [
            'Toe Cap' => 'safetytoecap',
            'Protective Midsole' => 'punctureresistant',
            'Fuel Oil Resistant' => 'oilandfuelresistantoutsole',
            'Slip Resistant' => 'slipresistantoutsole',
            'Energy Absorbing Heel' => 'heelenergyabsorption',
            'Metal Free' => 'metalfree',
            'Anti-static' => 'antistaticshoe',
            'Waterproof' => 'waterproof',
            'HRO Sole' => 'heatresistantoutsole',
            'ESD' => 'electrostaticdischarge',
            'Touch Screen' => 'touchscreen_glove',
        ],

        // Price list section => collection handle. A section that mixes kinds is a list of `pattern => handle`, tried in order
        // against the product's name, with `*` for the rest (no `*` leaves an unmatched product unplaced). A section that is not
        // here drafts its products as `unmapped_category`. The new leaves (tactical-footwear, hygiene-footwear, knee-protection)
        // are Blackrock's own ranges; nothing is forced into a near category (prompts/vendorsync-blackrock.md, Phase 2).
        'categories' => [
            'Safety Trainers' => 'safety-trainers',
            'Safety Shoes' => 'safety-shoes',
            'Traditional Safety Footwear' => ['/\bShoe\b/i' => 'safety-shoes', '*' => 'safety-boots'],
            'Waterproof Safety Footwear' => ['/Metatarsal|Composite/i' => 'metal-free-metatarsal', '*' => 'safety-boots'],
            'Composite (metal-free) Safety Footwear' => 'metal-free-metatarsal',
            'Wellingtons' => 'safety-wellingtons',
            'Tactical Footwear' => 'tactical-footwear',
            'Hygiene Safety Footwear' => 'hygiene-footwear',

            // The tree has one gloves leaf; the other vendors use it the same way.
            'Latex Grip Gloves' => 'gloves',
            'PU Grip Gloves' => 'gloves',
            'Nitrile Grip Gloves' => 'gloves',
            'Cut Resistant Grip Gloves' => 'gloves',
            'Waterproof Grip Gloves' => 'gloves',
            'Precision Handling Gloves' => 'gloves',
            'Other Blackrock Gloves' => 'gloves',
            'Traditional Gloves' => 'gloves',
            'Disposable Gloves' => 'gloves',

            // Every one is a hi-vis garment, and a hi-vis jacket is in High Visibility, not in Jackets (docs/data-contract.md).
            'Waistcoats/Vests' => 'high-visibility',
            'Coats & Bodywarmers' => 'high-visibility',
            'Knitwear' => 'high-visibility',
            'Trousers' => 'high-visibility',

            'Trousers & Shorts' => 'trousers-shorts',
            'Disposable Coveralls' => 'coveralls',
            'Respiratory Protection' => 'respiratory-protection',
            'Eye Protection' => 'eye-face-protection',
            'Ear Protection' => 'hearing-protection',
            'Head Protection' => ['/Helmet|Bump Cap/i' => 'hard-hats-helmets', '/Hat|Beanie/i' => 'hats-beanies-scarves'],
            'Thermal Clothing' => [
                '/Vest|Leggings/i' => 'base-layers',
                '/Microfleece/i' => 'jackets-fleeces',
                '/Woolly Hat|Neckwarmer/i' => 'hats-beanies-scarves',
                '/Gloves/i' => 'gloves',
                '/Socks/i' => 'socks',
                '/Insoles/i' => 'insoles-laces-shoe-care',
            ],
            'Other Protective Equipment' => [
                '/Knee Pads/i' => 'knee-protection',
                '/First Aid/i' => 'first-aid-medical',
                '/Overshoes/i' => 'overshoes',
            ],
            'Other Workwear' => [
                '/Waterproof/i' => 'waterproof-weather-protection',
                '/Socks/i' => 'socks',
                '/Belt/i' => 'other-accessories',
            ],
        ],
    ],

    // Stanley (ST), supplied by Work In Progress Ltd (the UK Stanley Black & Decker licensee), imported once from a wholesale
    // price list and a sales deck, not a live feed (docs/vendorsync.md, Stanley). One `PriceList` row is one product (its own
    // colour baked into its product code); `BarCodes` gives the authoritative sizes and EANs. Everything the files do not state
    // structurally (description, key points, construction detail) is hand-authored below from the deck's own wording, per style.
    'stanley' => [
        // Where the one workbook is read from: the newest .xlsx in the folder. Stays there after a run.
        'incoming_path' => env('VENDORSYNC_ST_INCOMING_PATH', storage_path('app/vendorsync/stanley/incoming')),

        'max_age_hours' => (int) env('VENDORSYNC_ST_MAX_AGE_HOURS', 0),

        'max_future_minutes' => 60,

        // The extracted deck photos, committed to the repo (public/images/vendor-sources/stanley), served from this app.
        'images_base' => rtrim((string) env('APP_URL', 'http://ff-ppe-store.test'), '/').'/images/vendor-sources/stanley/',

        // No stock quantity exists anywhere in the source files: every variant gets this flat assumed quantity (a stated
        // assumption, not vendor data; AskUserQuestion, 2026-12-07) until stock is set for real in the admin.
        'placeholder_stock' => 10,

        // PriceList `Product Code` is always `{style}-{colour code}` (and `BarCodes` adds `-{size}` for a sized style): the
        // colour code is shared across footwear and workwear with no collision, so one map covers both.
        'colour_codes' => [
            '179' => 'Stone',
            '101' => 'Black',
            '104' => 'Brown',
            '103' => 'Honey Nubuck',
            '001' => 'Black',
            '004' => 'Grey',
            '014' => 'Grey/Black',
            '123' => 'Multi',
        ],

        // One entry per style (the PriceList product code with its trailing colour code removed). `collection` is the
        // contract leaf. `images` maps a colour name to an ordered list of files in `images_base` (most self-hosted from
        // the Stanley Workwear UK licensee's own retail site, stanleyworkwear.co.uk, the same way as the sales deck: see
        // docs/vendorsync.md, Stanley); the first file is the main product-page image, the rest are detail shots. A
        // colour with no photo anywhere, or a style with no match on either source, is left out and the variant has no
        // image (draft reason `no_image`).
        'styles' => [
            'STA20087' => [
                'name' => 'Michigan',
                'collection' => 'safety-boots',
                'description' => "Built for premium performance in the toughest conditions, the Stanley Michigan boot features a dial lacing system for fast, precise adjustment and a secure fit that won't loosen on the job.\n\nDesigned for serious protection, it combines a fully waterproof construction with a steel toe and midsole, plus a heavy-duty heel counter for maximum stability.",
                'key_points' => ['Dial lacing system', 'Dual-density outsole', 'Steel toe and midsole', 'SR slip resistance', 'Premium leather upper', 'Waterproof design'],
                'toecap' => 'Steel',
                'midsole' => 'Steel',
                'outsole' => 'Dual-density',
                'upper' => 'Premium leather',
                'cut' => 'High-cut boot',
                'fastening' => 'Dial lacing system',
                'images' => ['Stone' => ['sta20087-stone-01.jpg', 'sta20087-stone-02.jpg', 'sta20087-stone-03.jpg', 'sta20087-stone-04.jpg', 'sta20087-stone-05.jpg', 'sta20087-stone-06.jpg', 'sta20087-stone-07.jpg'], 'Black' => ['sta20087-black-01.jpg', 'sta20087-black-02.jpg', 'sta20087-black-03.jpg', 'sta20087-black-04.jpg', 'sta20087-black-05.jpg', 'sta20087-black-06.jpg', 'sta20087-black-07.jpg']],
            ],
            'STA20080' => [
                'name' => 'Alberta',
                'collection' => 'safety-boots',
                'description' => "Built for comfort, convenience, and everyday worksite performance, the Stanley Alberta boot combines practical protection and modern styling.\n\nThe premium leather, padded collar, and tongue deliver a more comfortable fit throughout the day. A side stability system offers a secure fit and a stylish look, while a steel toe and midsole provide essential protection, supported by a rubber and EVA dual density outsole for cushioning, grip and SRC-rated slip resistance.",
                'key_points' => ['Side stability system', 'Dual-density outsole', 'Steel toe and midsole', 'SRC slip resistance', 'Premium nubuck upper'],
                'toecap' => 'Steel',
                'midsole' => 'Steel',
                'outsole' => 'Rubber/EVA dual-density',
                'upper' => 'Premium nubuck',
                'cut' => 'Boot',
                'fastening' => 'Lace',
                'images' => ['Stone' => ['sta20080-stone-01.jpg', 'sta20080-stone-02.jpg', 'sta20080-stone-03.jpg', 'sta20080-stone-04.jpg', 'sta20080-stone-05.jpg', 'sta20080-stone-06.jpg', 'sta20080-stone-07.jpg', 'sta20080-stone-08.jpg']],
            ],
            'STA10025' => [
                'name' => 'Tradesman',
                'collection' => 'safety-boots',
                'description' => "Built for comfort, convenience, and everyday worksite performance, the Stanley Tradesman boot combines practical protection and modern styling.\n\nThe premium leather, padded collar, and tongue deliver a more comfortable fit throughout the day. A steel toe and midsole provide essential protection, supported by a rubber and EVA dual density outsole for cushioning, grip and SRC-rated slip resistance.",
                'key_points' => ['Dual-density outsole', 'Steel toe and midsole', 'SRC slip resistance', 'Premium leather upper'],
                'toecap' => 'Steel',
                'midsole' => 'Steel',
                'outsole' => 'Rubber/EVA dual-density',
                'upper' => 'Premium leather',
                'cut' => 'Boot',
                'fastening' => 'Lace',
                'images' => ['Honey Nubuck' => ['sta10025-honey-nubuck.jpg']],
            ],
            'STA20059' => [
                'name' => 'Brampton',
                'collection' => 'safety-boots',
                // The deck does not cover this style at all: nothing beyond the price list's own name, safety rating and cost.
                'description' => null,
                'key_points' => [],
                'toecap' => null,
                'midsole' => null,
                'outsole' => null,
                'upper' => null,
                'cut' => null,
                'fastening' => null,
                'images' => ['Black' => ['sta20059-black-01.jpg', 'sta20059-black-02.jpg', 'sta20059-black-03.jpg', 'sta20059-black-04.jpg', 'sta20059-black-05.jpg', 'sta20059-black-06.jpg', 'sta20059-black-07.jpg', 'sta20059-black-08.jpg']],
            ],
            'STA20090' => [
                'name' => 'Belgrade Mid',
                'collection' => 'safety-trainers',
                'description' => "The Stanley Belgrade Mid is a lightweight safety shoe designed for workers who want the comfort and look of a modern trainer with the protection needed on site.\n\nThe mid-cut design gives added ankle support, while the steel toe provides dependable protection against impact and underfoot hazards. An action leather and mesh upper improves breathability and flexibility, supported by a gilley lace system that helps lock the foot in place for a secure fit.",
                'key_points' => ['Rubber/EVA outsole', '200 joule steel toe', 'Slip resistant and antistatic', 'Action leather and mesh upper', 'Mid-cut design'],
                'toecap' => 'Steel (200 joule)',
                'midsole' => null,
                'outsole' => 'Rubber/EVA',
                'upper' => 'Action leather and mesh',
                'cut' => 'Mid-cut trainer',
                'fastening' => 'Gilley lace system',
                'images' => ['Black' => ['sta20090-black-01.jpg', 'sta20090-black-02.jpg', 'sta20090-black-03.jpg', 'sta20090-black-04.jpg', 'sta20090-black-05.jpg', 'sta20090-black-06.jpg']],
            ],
            'STA20089' => [
                'name' => 'Belgrade Low',
                'collection' => 'safety-trainers',
                'description' => "The Stanley Belgrade Low is a modern safety shoe designed for workers who want protection with a more athletic, lightweight feel.\n\nBuilt with a steel toe for dependable safety, it also features a rubber and EVA outsole that delivers comfort, grip and flexibility throughout the day. The action leather and mesh upper improves breathability and movement, while the gilley lace support system helps create a secure, stable fit.",
                'key_points' => ['Rubber/EVA outsole', '200 joule steel toe', 'Slip resistant and antistatic', 'Action leather and mesh upper', 'Low-cut shoe design'],
                'toecap' => 'Steel (200 joule)',
                'midsole' => null,
                'outsole' => 'Rubber/EVA',
                'upper' => 'Action leather and mesh',
                'cut' => 'Low-cut trainer',
                'fastening' => 'Gilley lace system',
                'images' => ['Black' => ['sta20089-black-01.jpg', 'sta20089-black-02.jpg', 'sta20089-black-03.jpg', 'sta20089-black-04.jpg', 'sta20089-black-05.jpg', 'sta20089-black-06.jpg', 'sta20089-black-07.jpg']],
            ],
            'STA20097' => [
                'name' => 'Titan',
                'collection' => 'safety-boots',
                'description' => "Built for tough conditions where protection and durability matter most, the Stanley Titan boot steps up with full waterproof performance and reinforced protection in high-wear zones.\n\nThe steel toe and midsole deliver trusted safety, while the dual-density outsole absorbs impact and provides grip across demanding surfaces. A scuff cap and ladder grid are useful additions.",
                'key_points' => ['Waterproof lining', 'Dual-density outsole', 'Steel toe and midsole', 'Heel stability support', 'Additional scuff cap', 'Action leather upper'],
                'toecap' => 'Steel',
                'midsole' => 'Steel',
                'outsole' => 'Dual-density',
                'upper' => 'Action leather',
                'cut' => 'Boot',
                'fastening' => 'Lace',
                'images' => ['Black' => ['sta20097-black-01.jpg', 'sta20097-black-02.jpg', 'sta20097-black-03.jpg']],
            ],
            'STA20093' => [
                'name' => 'Rockstead',
                'collection' => 'safety-boots',
                'description' => "Built for convenience without sacrificing protection, the Stanley Rockstead pull-on boot delivers reliable worksite performance in a simple, easy-on design.\n\nThe premium leather upper is reinforced with a pro-nose and additional heel support for durability in high-wear areas, while the steel toe and midsole provide essential protection underfoot. The PU/rubber outsole offers comfort and hard wear.",
                'key_points' => ['Water resistant', 'Dual-density outsole', 'Steel toe and midsole', 'SRC slip resistance', 'Leather and mesh upper'],
                'toecap' => 'Steel',
                'midsole' => 'Steel',
                'outsole' => 'PU/rubber',
                'upper' => 'Leather and mesh',
                'cut' => 'Pull-on boot',
                'fastening' => 'Pull-on (no laces)',
                'images' => ['Brown' => ['sta20093-brown-01.jpg', 'sta20093-brown-02.jpg', 'sta20093-brown-03.jpg', 'sta20093-brown-04.jpg', 'sta20093-brown-05.jpg', 'sta20093-brown-06.jpg', 'sta20093-brown-07.jpg']],
            ],
            'STA20053A' => [
                'name' => 'Aramac',
                'collection' => 'safety-boots',
                'description' => "The Stanley Aramac is a premium heavy-duty safety boot built for workers who need maximum protection, durability and all-weather performance on site.\n\nDesigned with a full grain leather upper, reinforced toe guard and heel counter, it offers exceptional toughness in high-wear areas, while the steel toe and midsole provide reliable impact and underfoot protection. The rubber and EVA outsole gives all-day comfort.",
                'key_points' => ['Waterproof design', 'Dual-density outsole', 'Steel toe and midsole', 'Heel stability support', 'Reinforced toe guard', 'Full grain leather upper'],
                'toecap' => 'Steel',
                'midsole' => 'Steel',
                'outsole' => 'Rubber/EVA dual-density',
                'upper' => 'Full grain leather',
                'cut' => 'Boot',
                'fastening' => 'Lace',
                'images' => ['Black' => ['sta20053a-black-01.jpg', 'sta20053a-black-02.jpg', 'sta20053a-black-03.jpg', 'sta20053a-black-04.jpg', 'sta20053a-black-05.jpg', 'sta20053a-black-06.jpg', 'sta20053a-black-07.jpg'], 'Stone' => ['sta20053a-stone-01.jpg', 'sta20053a-stone-02.jpg', 'sta20053a-stone-03.jpg', 'sta20053a-stone-04.jpg', 'sta20053a-stone-05.jpg', 'sta20053a-stone-06.jpg']],
            ],
            'STW40092' => [
                'name' => 'Pinnacle Stretch Trousers',
                'collection' => 'trousers-shorts',
                'description' => "The Stanley Pinnacle Work Pant is built for tradesmen who need excellent flexibility and great storage throughout the day. Made from premium 240gsm stretch fabric, it offers hard-wearing performance with superb movement and a slimmer, more modern fit, with monotone branding.\n\nHolster pockets, two inset cargo pockets and Oxford nylon kneepad pockets provide the functionality needed for demanding work environments; an elasticated waistband, rubberised button and YKK zip complete the style.",
                'key_points' => ['Available in short and regular leg', 'Elasticated waistband', 'Inset front cargo pockets', 'Kneepad pockets', '240gsm premium stretch fabric'],
                'images' => ['Grey' => ['stw40092-grey-01.jpg', 'stw40092-grey-02.jpg', 'stw40092-grey-03.jpg', 'stw40092-grey-04.jpg', 'stw40092-grey-05.jpg', 'stw40092-grey-06.jpg', 'stw40092-grey-07.jpg'], 'Black' => ['stw40092-black-01.jpg', 'stw40092-black-02.jpg', 'stw40092-black-03.jpg', 'stw40092-black-04.jpg', 'stw40092-black-05.jpg', 'stw40092-black-06.jpg', 'stw40092-black-07.jpg']],
            ],
            'STW40020' => [
                'name' => 'Austin Trousers',
                'collection' => 'trousers-shorts',
                'description' => "The Stanley Austin Work Trouser is built for tradesmen who need durability, flexibility and practical storage throughout the day. Made from premium poly cotton, it offers hard-wearing performance with added movement and a more modern fit.\n\nHolster pockets, a side cargo pocket and Oxford nylon kneepad pockets provide the functionality needed for demanding work environments, while the rubberised inner waistband improves comfort during long days on site.",
                'key_points' => ['Holster pockets', 'Premium poly-cotton fabric', 'Top-loading kneepad pockets', 'Stretch gusset'],
                'images' => ['Grey/Black' => ['stw40020-grey-black-01.jpg', 'stw40020-grey-black-02.jpg', 'stw40020-grey-black-03.jpg', 'stw40020-grey-black-04.jpg', 'stw40020-grey-black-05.jpg', 'stw40020-grey-black-06.jpg']],
            ],
            'STW40089' => [
                'name' => 'Tough N Flex Trousers',
                'collection' => 'trousers-shorts',
                'description' => "The Stanley Tough N Flex Work Pant is built for tradesmen who need durability, flexibility and practical storage throughout the day. Made from premium 245gsm stretch ripstop fabric, it offers hard-wearing performance with added movement and a slimmer, more modern fit.\n\nHolster pockets, two side cargo pockets and Oxford nylon kneepad pockets provide the functionality needed for demanding work environments, while the branded soft-touch inner waistband improves comfort during long days on site.",
                'key_points' => ['Holster pockets', 'Premium stretch ripstop fabric', 'Kneepad pockets', '245gsm stretch ripstop fabric'],
                'images' => ['Grey' => ['stw40089-grey-01.jpg', 'stw40089-grey-02.jpg', 'stw40089-grey-03.jpg', 'stw40089-grey-04.jpg', 'stw40089-grey-05.jpg']],
            ],
            'STW40008' => [
                'name' => 'Huntsville Trousers',
                'collection' => 'trousers-shorts',
                'description' => "The Stanley Huntsville Work Pant is a reliable, no-nonsense option built for durability, comfort and everyday functionality on site. Made from premium 245gsm poly cotton 65/35 fabric, it offers a strong balance of toughness and comfort with a classic fit that suits a wide range of workers.\n\nHolster pockets and a side cargo pocket provide practical storage for tools and essentials, while the branded inner waistband and rubberised button add extra comfort and durability.",
                'key_points' => ['Holster pockets', 'Side cargo pockets', 'Classic fit', '245gsm poly cotton 65/35 fabric'],
                'images' => ['Black' => ['stw40008-black-01.jpg', 'stw40008-black-02.jpg', 'stw40008-black-03.jpg', 'stw40008-black-04.jpg', 'stw40008-black-05.jpg'], 'Grey' => ['stw40008-grey-01.jpg', 'stw40008-grey-02.jpg', 'stw40008-grey-03.jpg', 'stw40008-grey-04.jpg', 'stw40008-grey-05.jpg']],
            ],
            'STW40018' => [
                'name' => 'Lincoln Shorts',
                'collection' => 'trousers-shorts',
                'description' => "The Stanley Lincoln Work Short is built for practical comfort and functionality in warmer working conditions. Made from a premium 245gsm 65/35 poly cotton blend, it offers durable everyday performance with a standard fit that suits a wide range of jobs.\n\nHolster pockets and a side cargo pocket provide easy-access storage for tools and essentials, while the branded elastine inner waistband and rubberised button add extra comfort and durability.",
                'key_points' => ['Removable holster pockets', 'Side cargo pocket', '245gsm poly cotton 65/35 fabric'],
                'images' => ['Grey/Black' => ['stw40018-grey-black-01.jpg', 'stw40018-grey-black-02.jpg', 'stw40018-grey-black-03.jpg', 'stw40018-grey-black-04.jpg']],
            ],
            'STW40090' => [
                'name' => 'Core Motion Shorts',
                'collection' => 'trousers-shorts',
                'description' => "The Stanley Core Motion Short is built for comfort, flexibility and everyday performance in warmer conditions. Made from a lightweight 245gsm fabric with full 4-way stretch, it allows unrestricted movement, making it ideal for active work or casual wear.\n\nThe elasticated waistband with drawcord ensures a secure, comfortable fit, while multiple storage options, including a side cargo pocket, two side pockets and two rear pockets, provide practical functionality.",
                'key_points' => ['Elasticated waistband with drawcord', 'Two rear pockets', 'Side cargo pocket', '4-way stretch fabric'],
                'images' => ['Grey' => ['stw40090-grey-01.jpg', 'stw40090-grey-02.jpg', 'stw40090-grey-03.jpg', 'stw40090-grey-04.jpg']],
            ],
            'STW40053' => [
                'name' => 'Assent Jacket',
                'collection' => 'jackets-fleeces',
                'description' => "The Stanley Assent Jacket is a warm, water-resistant layer designed for comfort in wetter conditions. Made from ripstop material, it delivers reliable insulation with a casual, work-ready look, while the contrast shoulder detailing adds a modern outdoor-inspired finish.\n\nPractical storage comes from two side pockets and a zipped chest pocket. Finished with subtle reflective piping on the pockets, a high funnel neck, fold-away hood and adjustable cuffs and hem.",
                'key_points' => ['Fleece-lined collar with pack-away hood', 'Ripstop base fabric, fully mesh lined', 'Zip chest pocket', 'Two side pockets', 'Water resistant'],
                'images' => ['Black' => ['stw40053-black-01.jpg', 'stw40053-black-02.jpg', 'stw40053-black-03.jpg', 'stw40053-black-04.jpg', 'stw40053-black-05.jpg', 'stw40053-black-06.jpg']],
            ],
            'STW40085' => [
                'name' => 'Borden Fleece Jacket',
                'collection' => 'jackets-fleeces',
                'description' => "The Stanley Borden Fleece Jacket is a warm, easy-wearing layer designed for comfort in cooler conditions. Made from soft borg fleece, it delivers reliable insulation with a casual, work-ready look, while the contrast shoulder and chest pocket detailing adds a modern outdoor-inspired finish.\n\nPractical storage comes from two side pockets and a zipped chest pocket. Finished with subtle reflective piping on the collar.",
                'key_points' => ['Contrast shoulder and pocket detail', 'Borg fleece', 'Zip chest pocket', 'Two side pockets'],
                'images' => ['Grey' => ['stw40085-grey-01.jpg', 'stw40085-grey-02.jpg', 'stw40085-grey-03.jpg', 'stw40085-grey-04.jpg', 'stw40085-grey-05.jpg', 'stw40085-grey-06.jpg', 'stw40085-grey-07.jpg']],
            ],
            'STW40081' => [
                'name' => 'Banff Gilet',
                'collection' => 'jackets-fleeces',
                'description' => "The Stanley Banff Gilet is a lightweight insulated layer designed to deliver warmth, comfort and everyday versatility on and off the job.\n\nBuilt with durable nylon ripstop front and back panels, it offers reliable wear resistance while the narrow insulated baffle construction helps retain warmth without adding unnecessary bulk. Stretch side panels improve flexibility and movement.",
                'key_points' => ['Nylon ripstop fabric front and back', 'Power stretch side panels', 'Pockets on each side'],
                'images' => ['Black' => ['stw40081-black-01.jpg', 'stw40081-black-02.jpg', 'stw40081-black-03.jpg', 'stw40081-black-04.jpg', 'stw40081-black-05.jpg', 'stw40081-black-06.jpg']],
            ],
            'STW40006' => [
                'name' => 'Gadsden 1/4 Zip Fleece',
                'collection' => 'jackets-fleeces',
                'description' => "The Stanley Gadsden 1/4 Zip Fleece is a clean, lightweight layering piece designed for everyday comfort on and off the job. Made from soft 100% polyester micro fleece, it provides warmth without bulk, making it ideal for cooler mornings, warehouse work or casual site wear.\n\nThe reversed quarter zip adds a modern finish and easy temperature control, while the contrast panel design and embroidered Stanley branding give it a sharp, workwear-inspired look.",
                'key_points' => ['Embroidered logos', '100% polyester micro fleece', '1/4 zip design'],
                'images' => ['Black' => ['stw40006-black-01.jpg', 'stw40006-black-02.jpg', 'stw40006-black-03.jpg', 'stw40006-black-04.jpg', 'stw40006-black-05.jpg', 'stw40006-black-06.jpg', 'stw40006-black-07.jpg', 'stw40006-black-08.jpg']],
            ],
            'STW40068' => [
                'name' => 'Hudson Hoodie',
                'collection' => 'sweatshirts-hoodies',
                'description' => "The Stanley Hudson Performance Hoodie is a lightweight, everyday essential built for comfort, movement and casual workwear style. Made from 280gsm 100% polyester brush-back fleece, it delivers soft warmth and a smooth feel, making it ideal for cooler mornings, layering or day-to-day wear.\n\nThe lined hood with drawcord provides extra coverage, while the kangaroo pocket adds practical storage and hand warmth. Finished with a bold applique Stanley chest logo and self-fabric cuffs.",
                'key_points' => ['Hood with drawcord', 'Kangaroo pocket', 'Folded cuffs', 'Embroidered logo', '280gsm polyester brush-back fleece'],
                'images' => ['Black' => ['stw40068-black-01.jpg', 'stw40068-black-02.jpg', 'stw40068-black-03.jpg', 'stw40068-black-04.jpg', 'stw40068-black-05.jpg', 'stw40068-black-06.jpg']],
            ],
            'STW40080' => [
                'name' => 'Hampton 3-Pack T-Shirts',
                'collection' => 'tshirts-polos-shirts',
                'description' => "The Stanley Hampton Graphic T-Shirt is a versatile everyday staple designed for comfort, durability and casual workwear style. Made from a soft and breathable 65% polyester, 35% cotton blend, it delivers lightweight comfort with the durability needed for regular wear.\n\nThe graphic Stanley chest logo adds a bold branded look, while the ribbed crew neck and twin-needle hem and cuff construction provide a clean finish. Packaged with three different colours.",
                'key_points' => ['Ribbed crew neck', 'Modern chest print', 'Pack of 3', '65% polyester 35% cotton blend'],
                'images' => ['Multi' => ['stw40080-multi-01.jpg', 'stw40080-multi-02.jpg', 'stw40080-multi-03.jpg', 'stw40080-multi-04.jpg', 'stw40080-multi-05.jpg', 'stw40080-multi-06.jpg', 'stw40080-multi-07.jpg']],
            ],
            'STW40009' => [
                'name' => 'Internal Knee Pads',
                'collection' => 'other-ppe',
                'description' => 'The Stanley kneepad insert is one size fits most for all trouser models. These slip perfectly into any Stanley trouser knee pad pocket, making light work of tough kneeling tasks.',
                'key_points' => ['EVA cushioned material', 'One size', 'Fits any Stanley trouser kneepad pocket'],
                'images' => ['Black' => ['stw40009-black-01.jpg', 'stw40009-black-02.jpg']],
            ],
            'STW40010' => [
                'name' => 'Branded Belt',
                'collection' => 'other-accessories',
                'description' => 'This versatile workwear elasticated belt stretches to fit any waistline, thanks to its 35% elastine construction. The one-size-fits-all design means no more fussing with belt holes, complete with a Stanley branded metal buckle.',
                'key_points' => ['35% elastine construction', 'One size fits all', 'Stanley branded metal buckle'],
                'images' => ['Black' => ['stw40010-black-01.jpg', 'stw40010-black-02.jpg']],
            ],
        ],
    ],

    // Portwest (PW), imported once from the client's table of ten styles with their distributor prices, enriched from the
    // product pages of portwest.com (docs/vendorsync.md, Portwest). There is no data file and no feed: no scheduled run, and no
    // `vendorsync:stock PW`. `vendorsync:portwest-pages` saves each listed page, `vendorsync:catalogue PW` reads the saved pages.
    'portwest' => [
        'web' => [
            'base_url' => 'https://www.portwest.com',
            'path' => env('VENDORSYNC_PW_WEB_PATH', storage_path('app/vendorsync/portwest/web')),
            'user_agent' => 'CatalogueSync/1.0',
            'throttle_ms' => 1000,
            'timeout_seconds' => 20,
        ],

        // Portwest publishes no stock figure: every variant gets a quantity from `stock_min` to `stock_max`, worked out from
        // its SKU so a repeated run gives the same one (a stated placeholder, as for Stanley; the client asked for 40 to 100).
        'stock_min' => 40,
        'stock_max' => 100,

        // Boots are zero-rated for individual use (data-contract.md, VAT); a wellington is a boot. Every customer is charged 20%
        // anyway, so this only keeps the contract's class right. Not confirmed with the accountant.
        'zero_protective_collections' => ['safety-boots', 'safety-wellingtons'],

        // The client's table. `colours` are the Portwest colour codes sold, every colour and fit the style's page offers (the
        // client asked for all variants; the first is the colour of the link in the client's table). One page is fetched for each,
        // so another is one more code here and a run of `vendorsync:portwest-pages`, which warns of any code a page offers that
        // is not listed. A code that ends in S (`ORS`, `YES`) is the Short fit of the trouser. `cost` is the
        // distributor price in pounds, taken to be ex VAT. `name` is the client's own label, used only until a page is saved:
        // the product's name comes from portwest.com. `collection` is the contract leaf. `cut` and `fastening` are for footwear
        // only, from the product itself (the page does not say). The client's table named ES440 "ES1 Essential Hi-Vis Rain
        // Trouser" at the price of ES441, the trouser; portwest.com says ES440 is the Rain Jacket, so the price needs checking.
        'products' => [
            'ES440' => ['colours' => ['ORR', 'YER'], 'cost' => '4.75', 'name' => 'Orange Hi-vis waterproof jacket', 'collection' => 'high-visibility'],
            'ES277' => ['colours' => ['ORR', 'YER'], 'cost' => '4.60', 'name' => 'Orange Hi-vis longsleeve polo', 'collection' => 'high-visibility'],
            'ES441' => ['colours' => ['ORR', 'YER'], 'cost' => '4.75', 'name' => 'Orange Hi-vis over trouser', 'collection' => 'high-visibility'],
            'AP01' => ['colours' => ['B8R'], 'cost' => '3.45', 'name' => 'Thermal Waterproof glove', 'collection' => 'gloves'],
            'A174' => ['colours' => ['R8R'], 'cost' => '0.50', 'name' => 'Work Glove', 'collection' => 'gloves'],
            'ES460' => ['colours' => ['YER', 'ORR'], 'cost' => '11.25', 'name' => 'Yellow Traffic Jacket', 'collection' => 'high-visibility'],
            'ES304' => ['colours' => ['ORR', 'YER'], 'cost' => '7.50', 'name' => 'Orange Hoodie', 'collection' => 'high-visibility'],
            'EST46' => ['colours' => ['ORR', 'YER', 'ORS', 'YES'], 'cost' => '10.75', 'name' => 'Orange Cargo Trouser', 'collection' => 'high-visibility'],
            'FW95' => ['colours' => ['BKR', 'GNR', 'WHR', 'YER'], 'cost' => '10.75', 'name' => 'Portwest Wellington', 'collection' => 'safety-wellingtons', 'cut' => 'High', 'fastening' => 'Slip On'],
            'FW57' => ['colours' => ['BKR', 'BRR'], 'cost' => '34.75', 'name' => 'Steel Leather Ankle Boot', 'collection' => 'safety-boots', 'cut' => 'Mid', 'fastening' => 'Laces'],
        ],
    ],

    'images' => [
        // Total attempts per URL. Only connection errors, HTTP 5xx and 429
        // are retried; a 404 or 403 fails at once.
        'retries' => 3,

        // Seconds for one request in total, connect included. A host that
        // accepts the connection and then stalls runs to this limit.
        'timeout' => 60,

        // Seconds to wait for the connection alone (an unreachable host).
        'connect_timeout' => 10,

        // Pause between attempts, in milliseconds.
        'retry_backoff_ms' => 500,

        // Minimum milliseconds between the starts of two requests to one
        // host, across all workers. Every HTTP attempt takes its own slot.
        'throttle_ms' => 250,

        // A host's own gap, where it differs from `throttle_ms`. Portwest's datasheets are PDFs made on request: at 250 ms apart six of
        // twenty came back as an error page, and at 3 seconds apart they all came back as PDFs.
        'host_throttle_ms' => ['documents.portwest.com' => 3000],

        // Seconds the short lock that hands out those slots may be held, and
        // that a worker waits for it. The lock is never held during a request.
        'slot_lock_seconds' => 5,

        // Seconds kept back at the end of an image job (its timeout minus
        // this is the deadline for starting another download), for saving
        // media and writing the run report.
        'job_margin_seconds' => 60,

        'refresh_days' => 7,

        // Largest original, in megapixels, that is accepted. 0 is no limit, and
        // is the default: every image is decoded, shrunk to `max_width` and
        // stored as WebP, whatever the size of the original, with the memory
        // limit raised for the decode (ImageOptimiser). A value above 0
        // brings the old rule back: a larger original is replaced by its
        // smaller rendition when the vendor has one, and reported otherwise.
        'max_megapixels' => (float) env('VENDORSYNC_IMAGE_MAX_MEGAPIXELS', 0),

        // Largest original file accepted, in bytes. 0 is no limit (the default).
        'max_file_bytes' => (int) env('VENDORSYNC_IMAGE_MAX_FILE_BYTES', 0),

        // Every image is stored as WebP, at most this many pixels wide and never
        // enlarged. The conversions (thumb, medium, large) are made from it.
        'max_width' => 1200,

        // WebP quality, 1 to 100.
        'webp_quality' => 85,

        // A vendor's main images (the first picture of each colour) are cropped to their subject, tight on all four sides, so the
        // storefront can give every picture the same padding and align it to the bottom (the product cards, object-contain
        // object-bottom): the margins are CSS, not part of the stored file, and a change to them needs no new import. The subject
        // is found by SubjectAligner (the non-transparent area, or what differs from the corner colour on an opaque photo).
        'align' => [
            'vendors' => ['SJ', 'FS', 'BS', 'ST', 'BR', 'PW'],
            // Only products in these categories (contract handles); an empty list is every category, which is what is wanted: the
            // main image of every product of every listed vendor is cropped and has its plain background cut out. A top level category
            // means all the categories under it (products are in the leaves), so ['safety-footwear'] limits it to safety footwear.
            'collections' => [],
            // Room kept round the subject when it is cropped, as a share of its longer side (0.02 is 2%, never under 2 pixels): the
            // antialiased edge and a faint shadow are not clipped. Not a margin; the cards' padding is that.
            'padding' => 0.02,
            // Make the plain background of an opaque photo (Footsure's shoes on white) transparent before the subject is cropped, so
            // the storefront's card backdrop shows behind it as it does behind a cut-out picture (BackgroundRemover). Photos that
            // are not a studio shot on one colour are left alone.
            'remove_background' => true,
        ],

        // Where the vendor's pictogram icons are downloaded from (`vendorsync:pictograms`); `{name}` is the icon's name.
        'pictogram_url' => 'https://www.safetyjogger.com/static/safetyjogger/icon/industrial/{name}.png',
    ],

];
