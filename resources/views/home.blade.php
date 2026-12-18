{{-- The home page. What search engines may do with it is decided in App\Domain\Seo, never here. --}}
{{-- Order: hero, trust strip (its own band under the hero), industries, shop by category, PPE Health Check, shop by brand, best sellers, featured products, spotlight, video, buying guides, testimonials, recently viewed (only once something has been viewed), service strip. --}}
<x-layouts.storefront
    full-title="Safety Footwear, Workwear & PPE Supplier UK | Frontline Safety Gear"
    description="UK and EU trade supplier of certified safety footwear, workwear and PPE. Trusted brands, competitive bulk pricing and fast nationwide dispatch for business buyers."
    :canonical="url('/')"
    :full="true"
>
    <x-slot:head>
        <script type="application/ld+json">{!! (new App\Domain\Catalogue\Seo\SiteStructuredData)->toJson() !!}</script>
    </x-slot:head>

    {{-- Festive greeting pop-up (fixed over the page, once per visitor); remove after the season. --}}
    <x-home.seasonal-modal />

    <x-home.hero />

    <x-home.trust-strip />

    {{-- Intro and Shop by industry. --}}
    <div class="bg-surface-muted border-y border-border py-12 sm:py-16" data-home-industries>
        <x-ui.container>
            @php($intro = app(\App\Domain\Catalogue\Home\HomeIntroContent::class)->get())

            {{-- Two columns from md: the copy on the left, the promo video on the right. On a phone the video comes first. --}}
            <div class="grid items-center gap-8 md:grid-cols-2 lg:gap-12" data-home-intro>
                <div class="order-2 md:order-1" data-home-intro-copy>
                    {{-- The shared heading style, 20% larger (1.5rem to 1.8rem, 1.875rem to 2.25rem). The words are edited in the admin (Website Content, Home intro). --}}
                    @if ($intro['heading'] !== '')
                        <div class="[&_h2]:text-[1.6929rem] sm:[&_h2]:text-[2.11612rem]">
                            <x-ui.section-heading :title="$intro['heading']" />
                        </div>
                    @endif

                    @if ($intro['paragraphs'] !== [])
                        <div class="mt-4 w-full space-y-4 text-[1.1286rem] leading-relaxed text-ink-muted" data-industries-intro>
                            @foreach ($intro['paragraphs'] as $paragraph)
                                <p>{{ $paragraph }}</p>
                            @endforeach
                        </div>
                    @endif

                    {{-- Fixed key points (not edited in the admin). --}}
                    <ul class="mt-6 space-y-3 text-ink" data-home-intro-points>
                        @foreach (['One supplier for 4,400+ PPE products', 'Orders, tracking and invoices in your own dashboard', 'Free product trials and a personal account manager'] as $point)
                            <li class="flex items-start gap-3">
                                <svg aria-hidden="true" class="mt-0.5 size-5 shrink-0 text-brand-teal" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                <span>{{ $point }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <x-home.intro-video class="order-1 md:order-2" />
            </div>
        </x-ui.container>

        {{-- The heading of the industry row, at the standard section heading size like Shop by category below it. --}}
        <x-ui.container class="mt-10" data-industries-heading>
            <x-ui.section-heading title="Shop by industry" />
        </x-ui.container>

        <x-ui.container class="mt-6">
            <x-home.shop-by-industry />
        </x-ui.container>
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
