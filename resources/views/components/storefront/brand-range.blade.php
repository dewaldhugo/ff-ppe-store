{{-- The products of one brand as a grid of the listing cards (BrandRange). Nothing is drawn when the brand has none. --}}
@if ($products !== [])
    <ul class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-5" data-brand-range>
        @foreach ($products as $product)
            <x-storefront.product-card :product="$product" data-brand-product />
        @endforeach
    </ul>
@endif
