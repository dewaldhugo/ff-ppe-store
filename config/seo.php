<?php

declare(strict_types=1);

return [

    /*
    | Route names that must never be indexed (App\Domain\Seo\SeoRobots). Everything else is `index, follow`.
    | Patterns use Str::is wildcards. This list and the non-production rule are the only robots logic in the app.
    */
    'noindex_routes' => [
        'search', 'search.*',
        'quote',
        'compare', 'compare.*',
        'login', 'register', 'logout', 'password.*', 'verification.*',
        'account', 'account.*',
        'cart',
        'checkout', 'checkout.*',
        'favourites', 'favourites.*',
        'unsubscribe',
    ],

    /*
    | The `<lastmod>` of the pages that have no products behind them. A page is only worth a new date when its
    | words change: bump the date here when you edit the page. The defaults are the dates of the last commit that
    | touched each view. Keys are route names. A route in the sitemap with no entry here gets `default_lastmod`.
    */
    'static_pages' => [
        'home' => '2026-12-13',
        'about' => '2026-12-13',
        'contact' => '2026-12-13',
        'wear-trials' => '2026-12-13',
        'size-guide' => '2026-12-13',
        'technical-features' => '2026-12-13',
        'videos' => '2026-12-13',
        'tiger-grip' => '2026-12-13',
        'careers' => '2026-12-13',
        'terms' => '2026-12-11',
        'privacy' => '2026-12-12',
        'cookies' => '2026-12-12',
        'accessibility' => '2026-12-11',
        'delivery' => '2026-12-11',
        'returns' => '2026-12-11',
    ],

    'default_lastmod' => '2026-12-13',

    'sitemap' => [
        // Google allows 50,000 URLs and 50 MB per file. 10,000 leaves a wide margin.
        'urls_per_file' => 10000,

        // Where `seo:sitemaps` writes the files (served by SitemapController). Under storage so a release switch keeps them.
        'directory' => storage_path('app/sitemaps'),
    ],

    /*
    | The search title (without the site name, which is added) and the first sentence of the meta description of a
    | category page, by the collection's contract handle (App\Domain\Seo\ListingMeta). The wording follows the terms
    | buyers search for, and only says what the category holds. A category with no entry keeps its plain name. Put
    | the main keyword first, as search results cut a long title. Filtered, searched and paged listings
    | never use these.
    */
    'listing_meta' => [
        'safety-footwear' => ['Safety Footwear UK: Boots, Shoes & Trainers', 'Buy safety footwear in the UK: S1P and S3 safety boots, shoes, trainers and wellingtons from trusted brands.'],
        'safety-boots' => ['Safety Boots UK: Steel Toe Cap Work Boots', 'Shop safety boots in the UK, from S1P and S3 steel toe cap work boots to metal free and lightweight styles.'],
        'safety-shoes' => ['Safety Shoes UK: Lightweight Work Shoes', 'Shop safety shoes in the UK: lightweight, slip resistant work shoes with toe protection in S1, S1P and S3 classes.'],
        'safety-trainers' => ['Safety Trainers UK: Lightweight Work Trainers', 'Shop safety trainers in the UK: comfortable, lightweight work trainers with protective toe caps.'],
        'safety-wellingtons' => ['Safety Wellington Boots UK', 'Shop safety wellington boots in the UK: waterproof, slip resistant wellingtons with protective toe caps.'],
        'occupational-footwear' => ['Occupational Footwear UK for Work', 'Shop occupational footwear in the UK: work shoes and boots without a safety toe cap for hospitality, care and light industry.'],
        'metal-free-metatarsal' => ['Metal Free & Metatarsal Safety Boots UK', 'Shop metal free and metatarsal safety boots in the UK, for workplaces that need non-metallic or extra protection over the foot.'],
        'tactical-footwear' => ['Tactical & Emergency Services Footwear UK', 'Shop tactical and emergency services footwear in the UK: boots and shoes for police, security and rescue teams.'],
        'hygiene-footwear' => ['Hygiene Footwear UK for Business Buyers', 'Shop hygiene footwear in the UK: easy clean work footwear for food, healthcare and other hygiene-sensitive workplaces.'],
        'non-safety-footwear' => ['Work Shoes, Boots & Trainers UK', 'Shop work shoes, boots, trainers and wellingtons without safety toe caps, for UK businesses and their teams.'],
        'apparel' => ['Workwear UK: Jackets, Trousers & Hi Vis', 'Shop workwear in the UK: work jackets, trousers, shirts, hoodies, hi vis and weather protection.'],
        'high-visibility' => ['High Visibility Workwear & Hi Vis Clothing', 'Shop high visibility workwear in the UK: hi vis jackets, vests, trousers and shirts for roadside, site and warehouse work.'],
        'jackets-fleeces' => ['Work Jackets, Body Warmers & Fleeces UK', 'Shop work jackets, body warmers and fleeces in the UK, for warmth and weather protection on the job.'],
        'trousers-shorts' => ['Work Trousers & Shorts UK', 'Shop work trousers and shorts in the UK: hard wearing, practical styles for trades, site and warehouse teams.'],
        'tshirts-polos-shirts' => ['Work T-Shirts, Polo Shirts & Shirts UK', 'Shop work t-shirts, polo shirts and shirts in the UK, for uniforms and everyday work.'],
        'sweatshirts-hoodies' => ['Work Sweatshirts & Hoodies UK', 'Shop work sweatshirts and hoodies in the UK, for warm, practical uniforms and everyday work.'],
        'waterproof-weather-protection' => ['Waterproof Workwear UK', 'Shop waterproof workwear in the UK: waterproof jackets, trousers and weather protection for outdoor workers.'],
        'flame-retardant-arc-flash' => ['Flame Retardant & Arc Flash Workwear UK', 'Shop flame retardant and arc flash workwear in the UK, for workers exposed to heat, flame or electrical arcs.'],
        'ppe-gear' => ['PPE Equipment UK: Gloves, Eyewear & Head Protection', 'Shop PPE equipment in the UK: safety gloves, eye and face protection, hard hats, hearing and respiratory protection.'],
        'gloves' => ['Safety Gloves UK: Cut Resistant Work Gloves', 'Shop safety gloves in the UK: cut resistant, grip and protective work gloves for industrial use.'],
        'eye-face-protection' => ['Safety Glasses & Eye Protection UK', 'Shop safety glasses, goggles and face protection in the UK, for workplace eye safety.'],
        'hard-hats-helmets' => ['Safety Helmets & Hard Hats UK', 'Shop safety helmets and hard hats in the UK, for construction, industry and work at height.'],
        'hearing-protection' => ['Hearing Protection UK', 'Shop hearing protection in the UK: ear defenders and earplugs for noisy industrial environments.'],
        'respiratory-protection' => ['Respiratory Protection Equipment UK', 'Shop respiratory protection in the UK: masks and respirators for dust, fumes and airborne hazards.'],
        'fall-protection' => ['Fall Protection Equipment UK', 'Shop fall protection equipment in the UK: harnesses, lanyards and fall arrest gear for work at height.'],
        'socks' => ['Work Socks UK: Thermal & Safety Boot Socks', 'Shop work socks in the UK, including thermal and safety boot socks.'],
        'insoles-laces-shoe-care' => ['Safety Boot Insoles, Laces & Shoe Care', 'Shop safety boot insoles, replacement laces and shoe care in the UK.'],
    ],

    /*
    | Brands removed for good with `catalogue:remove-brands`. Their product pages (/products/{prefix}...) and brand pages
    | answer 410 Gone, not 404, so search engines drop them sooner (App\Domain\Seo\GoneUrls). A product slug starts with the
    | brand's slug (Str::slug(brand . ' ' . name)), so a prefix is the slug and a hyphen. A product that still exists is
    | never answered with 410. Add a removed brand here when you remove it.
    */
    'gone' => [
        'product_prefixes' => [
            'all-saints-', 'bearpaw-', 'boudavida-', 'castore-', 'columbia-', 'divaz-', 'dune-',
            'florence-by-mills-', 'herschel-bags-', 'karen-millen-', 'sperry-', 'ted-baker-', 'juicy-couture-',
        ],
        'brand_slugs' => [
            'all-saints', 'bearpaw', 'boudavida', 'castore', 'columbia', 'divaz', 'dune',
            'florence-by-mills', 'herschel-bags', 'karen-millen', 'sperry', 'ted-baker', 'ted-baker-sport', 'juicy-couture',
        ],
    ],

];
