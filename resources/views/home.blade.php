{{-- The home page. Search engines are kept out site-wide by STORE_NOINDEX. --}}
{{-- Order: hero, trust strip (its own band under the hero), industries, shop by category, PPE Health Check, shop by brand, best sellers, featured products, spotlight, video, buying guides, testimonials, recently viewed (only once something has been viewed), service strip. --}}
<x-layouts.storefront
    full-title="Frontline Safety Gear"
    description="Streamline your site procurement with a single, dependable UK & EU trade supplier. We stock certified head-to-toe PPE, workwear, and safety footwear ready for rapid nationwide dispatch and competitive bulk pricing."
    :canonical="url('/')"
    :full="true"
>
    <x-slot:head>
        <script type="application/ld+json">{!! (new App\Domain\Catalogue\Seo\SiteStructuredData)->toJson() !!}</script>
    </x-slot:head>

    <x-home.hero />

    <x-home.trust-strip />

    {{-- Industries slider. --}}
    <div class="bg-surface-muted border-y border-border py-12 sm:py-16" data-home-industries>
        <x-ui.container>
            {{-- The shared heading style, 20% larger (1.5rem to 1.8rem, 1.875rem to 2.25rem). --}}
            <div class="[&_h2]:text-[1.6929rem] sm:[&_h2]:text-[2.11612rem]">
                <x-ui.section-heading title="Workplace Protection Simplified" />
            </div>

            {{-- Two paragraphs of the client's copy, not a heading, above the industry slider. --}}
            <div class="mt-4 w-full space-y-4 text-[1.1286rem] leading-relaxed text-ink-muted" data-industries-intro>
                <p>Behind every successful business is a workforce that deserves to feel safe, comfortable and protected. At Frontline Safety Gear, we partner with businesses to create safer working environments, delivering complete head-to-toe protection - from specialist head, eye, hearing, respiratory and hand protection to high-performance workwear and safety footwear.</p>
                <p>Through expert product guidance, dependable delivery, dedicated account management and intelligent digital procurement solutions, we help businesses simplify procurement, improve operational efficiency and focus on what matters most - protecting their people.</p>
            </div>
        </x-ui.container>

        {{-- The heading of the industry row, at the standard section heading size like Shop by category below it. --}}
        <x-ui.container class="mt-10" data-industries-heading>
            <x-ui.section-heading title="Shop by industry" />
        </x-ui.container>

        <div class="mt-6">
            <x-industry-slider />
        </div>
    </div>

    {{-- Shop by category: the five top-level categories, as on /shop, each with its picture (App\Domain\Catalogue\Menu\CategoryCardImage). --}}
    <div class="py-12 sm:py-16" data-home-categories>
        <x-ui.container>
            <x-ui.section-heading title="Shop by category">Choose a category, or search by name, brand or safety class.</x-ui.section-heading>

            {{-- A search with a category to look in, then the cards, then the way to the page of every category. --}}
            <x-storefront.category-search class="mt-6" />

            <x-storefront.category-grid class="mt-8" />

            <p class="mt-8 text-center" data-browse-all-categories>
                <x-ui.button-outline :href="route('shop')" shape="md">Browse all categories</x-ui.button-outline>
            </p>
        </x-ui.container>
    </div>

    <x-home.health-check />

    <x-home.brand-strip />

    <x-home.best-sellers />

    <x-home.product-picks />

    <x-home.featured-products />

    <x-home.video-banner />

    <x-home.guides />

    <x-home.testimonials />

    {{-- What this visitor opened lately: nothing is drawn until something has been viewed. --}}
    <x-storefront.recently-viewed band class="mx-auto w-full max-w-7xl px-4 sm:px-6 lg:px-8 2xl:max-w-[92rem]" data-home-recent />

    <x-home.service-strip />
</x-layouts.storefront>
