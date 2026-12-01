{{-- Ten published products, five random ones from Safety Footwear and five from PPE & Gear, shown in random order, a new pick on every page load. At the largest breakpoint (2xl) all ten show, two rows of five; below it the last two are hidden, so it is two rows of four on desktop and four of two on mobile, and no row is ever a single product. Each card is one link. --}}
@if ($products->isNotEmpty())
    <section class="py-12 sm:py-16" aria-labelledby="home-products" data-home-products>
        <x-ui.container>
            <x-ui.section-heading id="home-products" title="Featured products" />

            <ul class="mt-8 grid grid-cols-2 gap-4 md:grid-cols-4 2xl:grid-cols-5">
                {{-- The same card as the listings (colour swatches, out of stock, compare and favourite icons); the last two are hidden below 2xl. --}}
                @foreach ($products as $product)
                    <x-storefront.product-card :product="$product" :class="$loop->index >= 8 ? 'max-2xl:hidden' : ''" data-home-product />
                @endforeach
            </ul>
        </x-ui.container>
    </section>
@endif
