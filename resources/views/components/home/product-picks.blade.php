{{-- Twelve published products, six random ones from Safety Footwear and six from PPE & Gear, shown in random order, a new pick on every page load. Two rows of six from lg, four rows of three on a tablet and six of two on a phone, so no row is ever a single product. Each card is one link. --}}
@if ($products->isNotEmpty())
    <section class="py-12 sm:py-16" aria-labelledby="home-products" data-home-products>
        <x-ui.container>
            <x-ui.section-heading id="home-products" title="Featured products" />

            <ul class="mt-8 grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
                {{-- The same card as the listings (colour swatches, out of stock, compare and favourite icons). --}}
                @foreach ($products as $product)
                    <x-storefront.product-card :product="$product" data-home-product />
                @endforeach
            </ul>
        </x-ui.container>
    </section>
@endif
