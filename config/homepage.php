<?php

declare(strict_types=1);

return [

    /*
     * The hero heading. One is picked at random on every page load. Plain text only (it is
     * escaped when shown), so write an apostrophe as a plain ' and not an HTML entity.
     */
    'hero_headings' => [
        'Designed for the People Who Keep Everything Moving.',
        'Trusted protection for every shift.',
        'Certified gear built for the toughest sites.',
    ],

    /**
     * The heading and text under the hero. These are the standard words; staff can replace them in the admin (Website Content, Home
     * intro), and what is saved there is shown instead. Plain text, escaped when shown.
     */
    'intro' => [
        'heading' => 'Workplace Protection Simplified',
        'paragraphs' => [
            'Behind every successful business is a workforce that deserves to feel safe, comfortable and protected. At Frontline Safety Gear, we partner with businesses to create safer working environments, delivering complete head-to-toe protection - from specialist head, eye, hearing, respiratory and hand protection to high-performance workwear and safety footwear.',
            'Through expert product guidance, dependable delivery, dedicated account management and intelligent digital procurement solutions, we help businesses simplify procurement, improve operational efficiency and focus on what matters most - protecting their people.',
        ],
    ],

    /*
     * The "Shop by standard" chips on the home page. Each links to the
     * safety-footwear listing filtered by one facet value. `facet` is a
     * ListingQuery facet (safety_class or features). The label is the
     * feature's own label unless `label` is set here.
     *
     * Before launch, check on the real catalogue that every chip returns
     * products (see the Launch checklist in CLAUDE.md).
     */
    'standards' => [
        ['facet' => 'safety_class', 'value' => 'S1P'],
        ['facet' => 'safety_class', 'value' => 'S3'],
        ['facet' => 'features', 'value' => 'ESD', 'label' => 'ESD'],
        ['facet' => 'features', 'value' => 'METAL_FREE'],
        ['facet' => 'features', 'value' => 'WR', 'label' => 'Waterproof'],
    ],

    /*
     * The trust strip under the industries slider. Each slot is one short claim, shown with its
     * own icon (resources/views/components/home/trust-strip.blade.php). An empty slot is not
     * rendered.
     */
    'trust' => [
        'Certified Protection',
        'Fast, Reliable Delivery',
        'Free Wear Trials',
        'Exclusive, Trade Pricing',
    ],

    /*
     * The "Shop by industry" tiles (resources/views/components/home/shop-by-industry.blade.php), in the order shown
     * (alphabetical, so buyers can scan for theirs). `slug` names the pictures, public/images/industries/{slug}-432.webp
     * and {slug}-864.webp (4:5 portrait, colour grade already applied). `label` is the words on the tile. `industries` are
     * the values of the `industry` filter the tile links to, spelled exactly as the product data has them (the
     * `industries` attribute); several values show products from any of them (the facet is OR within itself).
     */
    'industries' => [
        ['slug' => 'assembly', 'label' => 'Assembly', 'industries' => ['Assembly']],
        ['slug' => 'automotive', 'label' => 'Automotive', 'industries' => ['Automotive']],
        ['slug' => 'chemical', 'label' => 'Chemical', 'industries' => ['Chemical']],
        ['slug' => 'cleaning', 'label' => 'Cleaning', 'industries' => ['Cleaning']],
        ['slug' => 'construction', 'label' => 'Construction', 'industries' => ['Construction']],
        // One tile for two industry tags. Both industries keep their own filter on the product pages.
        ['slug' => 'food-hospitality', 'label' => 'Food & Hospitality', 'industries' => ['Food & beverages', 'Catering']],
        ['slug' => 'industry', 'label' => 'Industry', 'industries' => ['Industry']],
        ['slug' => 'logistics', 'label' => 'Logistics', 'industries' => ['Logistics']],
        ['slug' => 'medical', 'label' => 'Medical', 'industries' => ['Medical']],
        ['slug' => 'mining', 'label' => 'Mining', 'industries' => ['Mining']],
        ['slug' => 'oil-gas', 'label' => 'Oil & Gas', 'industries' => ['Oil & Gas']],
        ['slug' => 'tactical', 'label' => 'Tactical', 'industries' => ['Tactical']],
    ],

    /*
     * The video section under the industries slider. The heading and intro frame it; the videos below are shuffled
     * on every page load and shown `count` (2) at a time, side by side, with arrows to page through them. None plays
     * until the visitor presses play. `src` is the full file URL (a #t=1 fragment makes the browser show the frame
     * one second in instead of a black box; the page adds it when it is missing). Optional: `caption` (a line under
     * the player, the label is used when there is none), `link` (a `route` name and a `label`, shown beside the
     * caption), `loop` and `preload`. There is no poster image: the frame one second in is the picture shown before
     * play. The files are hosted by frontline-footwear.com, not by this site, so a video that is moved or removed
     * there stops playing here: check them now and then.
     *
     * Only footwear and technology clips rotate for now. The others are kept in `videos_held` until their
     * categories launch (workwear, gloves, head protection): move one up to `videos` then. The captions are worded
     * from each clip's own title: the client should confirm them.
     */
    'video_section' => [
        'title' => 'See how it works',
        'intro' => 'Short product clips covering key site features, from footwear to full head-to-toe protection',
        'count' => 2,
    ],

    'videos' => [
        ['label' => 'Professional applications', 'src' => 'https://frontline-footwear.com/shop/datasheets/PROFESSIONAL%20APPLICATIONS_360p.mp4#t=1', 'caption' => 'Safety footwear for professional workplaces.', 'link' => ['route' => 'shop', 'label' => 'Shop safety footwear']],
        ['label' => 'Industrial applications', 'src' => 'https://frontline-footwear.com/shop/datasheets/INDUSTRIAL%20APPLICATIONS_360p.mp4#t=1', 'caption' => 'Safety footwear for industrial workplaces.', 'link' => ['route' => 'shop', 'label' => 'Shop safety footwear']],
        ['label' => 'Tiger Grip technology', 'src' => 'https://frontline-footwear.com/shop/datasheets/TIGER%20GRIP%20TECHNOLOGY_360p.mp4#t=1', 'caption' => 'How the Tiger Grip technology works.', 'link' => ['route' => 'technical-features', 'label' => 'See the technical features']],
        ['label' => 'Midsoles', 'src' => 'https://frontline-footwear.com/shop/datasheets/MIDSOLES_360p.mp4#t=1', 'caption' => 'What the midsole does in safety footwear.', 'link' => ['route' => 'technical-features', 'label' => 'See the technical features']],
        ['label' => 'Toecaps', 'src' => 'https://frontline-footwear.com/shop/datasheets/TOECAPS_360p.mp4#t=1', 'caption' => 'The toe caps used in safety footwear.', 'link' => ['route' => 'technical-features', 'label' => 'See the technical features']],
        ['label' => 'Slip resistance', 'src' => 'https://frontline-footwear.com/shop/datasheets/SLIP%20RESISTANCE_360p.mp4#t=1', 'caption' => 'How slip resistance is built into safety footwear.', 'link' => ['route' => 'technical-features', 'label' => 'See the technical features']],
        ['label' => 'Tiger Grip', 'src' => 'https://frontline-footwear.com/shop/datasheets/TIGERGRIP_540p%20.mp4#t=1', 'preload' => 'metadata', 'caption' => 'Tiger Grip in use.', 'link' => ['route' => 'technical-features', 'label' => 'See the technical features']],
        ['label' => 'Taman', 'src' => 'https://frontline-footwear.com/shop/datasheets/TAMAN.mp4#t=1', 'preload' => 'metadata', 'link' => ['route' => 'shop', 'label' => 'Shop safety footwear']],
        ['label' => 'CADOR colours that work', 'src' => 'https://frontline-footwear.com/shop/datasheets/CADOR%20Colours%20that%20work.mp4#t=1', 'loop' => true, 'preload' => 'metadata', 'caption' => 'The CADOR range, in a choice of colours.', 'link' => ['route' => 'shop', 'label' => 'Shop safety footwear']],
    ],

    // Clips for products that are not on the site yet. Not shown: move one to `videos` when its category launches.
    'videos_held' => [
        ['label' => 'Eye protection', 'src' => 'https://frontline-footwear.com/shop/datasheets/EYE%20PROTECTION_360p.mp4#t=1'],
        ['label' => 'Head protection', 'src' => 'https://frontline-footwear.com/shop/datasheets/HEAD%20PROTECTION_360p.mp4#t=1'],
        ['label' => 'High visibility clothing', 'src' => 'https://frontline-footwear.com/shop/datasheets/HIGH%20VISIBILITY%20CLOTHING_360p.mp4#t=1'],
        ['label' => 'Work jackets', 'src' => 'https://frontline-footwear.com/shop/datasheets/WORK%20JACKETS_360p%20(1).mp4#t=1'],
    ],

    /*
     * The Product Spotlight, below the featured products: one campaign picked at random on every page load,
     * shown as its image beside the brand, the product's name, the product's own long description (read from the
     * catalogue, not written here), the price for signed-in customers and a button to the product page. `slug` is
     * the product's URL slug. A campaign whose product is not in the catalogue, or is not published, is left out,
     * and with none left the section is not shown. Images are in public/images/home.
     */
    'spotlights' => [
        [
            'slug' => 'safety-jogger-cador',
            'file' => 'cador-colours-that-work',
            'webp' => true,
            'alt' => 'CADOR S1 P safety trainer in yellow, green, blue, pink, red and grey, with its AirBlaze ventilation, SRC slip resistance, ESD, SJ Foam footbed and steel toe cap and midsole.',
            'width' => 1200,
            'height' => 1563,
        ],
        [
            'slug' => 'safety-jogger-topskate-s3s-low',
            'file' => 'topskate-s3s-safety-sneaker',
            'webp' => false,
            'alt' => 'TOPSKATE S3S, the safety sneaker you can lean on, in light grey, dark grey and blue.',
            'width' => 1200,
            'height' => 1518,
        ],
        [
            'slug' => 'safety-jogger-maximus',
            'file' => 'maximus-helmet',
            'webp' => false,
            'alt' => 'MAXIMUS safety helmet with ERT Energy Reduction Technology, in yellow, white and blue.',
            'width' => 1200,
            'height' => 1508,
        ],
    ],

    /*
     * The "Shop by brand" logo strip, straight under the trust strip. The brands are the storefront's own
     * (BrandDirectory, the same as /brands): those with published products, most products first, up to `limit`, in a row that drifts slowly left.
     * Each logo links to that brand's products. With no brand to show the section is left out.
     */
    'brands' => [
        'title' => 'Shop by brand',
        'limit' => 12,
    ],

    /*
     * The buying guides row, between the video and the testimonials: one card per item, each a link to a page
     * of the site by its route name. `title` and `text` frame the page, `link` is the link's words, `icon` is
     * the picture beside the title (`ruler` or `shield`; none when left out or unknown), `panel` is a
     * picture on a white panel beside the words, shown whole and with no overlay (`file` in public/images/home, `width`, `height` and its `alt`
     * words, and `padded` => false to run the picture edge to edge; below the words on a phone): a diagram, or a photo that should be seen whole. `image` is a photo behind the card under a dark
     * charcoal overlay (`file`, `width` and `height`; the overlay is at least 62% charcoal, for white words over a bright photo). A card has a
     * panel or a photo, not both (a photo wins); a plain white card when it has neither. Both cards use a panel, 816 x 550: the size guide's
     * is a photograph supplied by the client (a worker lacing a boot on scaffolding), the technical features' a diagram supplied by the
     * client (a Safety Jogger boot with its icons). An item whose route does not exist is left out, and with none left the section is
     * not shown.
     */
    'guides' => [
        'title' => 'Buying guides',
        'intro' => 'Choose the right size and the right protection, first time.',
        'items' => [
            [
                'route' => 'size-guide',
                'icon' => 'ruler',
                'panel' => [
                    'file' => 'guide-size-guide-panel.jpg',
                    'width' => 816,
                    'height' => 550,
                    'alt' => 'A worker lacing up a safety boot on a scaffold platform, getting the fit right',
                    // A photo fills its panel, edge to edge; a diagram on a white ground keeps the padding round it.
                    'padded' => false,
                ],
                'title' => 'Size guide',
                'text' => 'UK to EU size conversions and measuring advice for footwear, workwear and gloves.',
                'link' => 'Open the size guide',
            ],
            [
                'route' => 'technical-features',
                'icon' => 'shield',
                'panel' => [
                    'file' => 'guide-technical-features-diagram.webp',
                    'width' => 816,
                    'height' => 550,
                    'alt' => 'A cutaway of a Safety Jogger safety boot, with its safety icons: waterproof, anti-static, fire resistant, slip resistant and more',
                ],
                'title' => 'Technical features',
                'text' => 'Safety icons, toe caps, slip resistance, waterproofing, ESD and more, explained.',
                'link' => 'See technical features',
            ],
        ],
    ],

    /*
     * Customer testimonials, between the featured products and the service strip. Each has the words (`quote`), the
     * `role` of the person and the `sector` they work in; nobody is named. With no items the section is not shown.
     * The copy is the client's own. It must stay genuine and attributable: confirm each one with the person it is
     * from, and with the client, before launch (docs/launch-checklist.md). Some of what they say is about products
     * and brands the site does not sell yet (eyewear, height safety, Stanley, Helly Hansen), so read them against
     * the range on the day the site goes live. No dashes in the copy.
     */
    'testimonials' => [
        'title' => 'What our customers say',
        'items' => [
            [
                'quote' => 'Before switching to Frontline, we were juggling three different vendors just to cover footwear, eyewear, and height safety. Consolidating our PPE spend into a single trade account cut our admin time in half, and having instant access to brands like Safety Jogger, Stanley, and Helly Hansen in one place makes site restocks effortless.',
                'role' => 'Procurement Manager',
                'sector' => 'Logistics & Warehousing',
            ],
            [
                'quote' => "When you're kitting out 150+ site operatives, compliance isn't negotiable, but getting staff to actually wear their gear is half the battle. Frontline's range of EN ISO 20345 safety footwear and ergonomic helmets hits the sweet spot between strict site standards and genuine all-day comfort. Return rates and comfort complaints dropped immediately.",
                'role' => 'Health & Safety Lead',
                'sector' => 'Commercial Construction',
            ],
            [
                'quote' => 'Reliable stock, sharp trade pricing, and zero chasing for tracking numbers. Exactly what a PPE supplier should be.',
                'role' => 'Site Manager',
                'sector' => 'Civil Engineering',
            ],
        ],
    ],

    /*
     * The PPE Health Check band, above "Shop by brand". The words are the client's; the survey address is config('store.ppe_health_check_url').
     * The scorecard rows are an illustration, shown as an example: made-up scores, not anyone's result.
     */
    'health_check' => [
        'eyebrow' => 'Free PPE scorecard',
        'title' => 'Is Your PPE Costing You More Than It Should?',
        'text' => 'Discover hidden gaps in PPE compliance, workforce protection and supply reliability. Take our free 3-minute assessment and see where your business could reduce risk, save time and cut unnecessary costs.',
        'note' => 'Free. 12 questions. About 3 minutes.',
        'example' => [
            ['label' => 'Compliance and Standards', 'score' => 72],
            ['label' => 'Selection and Fit', 'score' => 58],
            ['label' => 'Purchasing and Spend', 'score' => 44],
        ],
    ],

];
