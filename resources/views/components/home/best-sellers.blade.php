{{-- Best sellers: the twelve products with the most units on placed orders (App\Domain\Catalogue\Home\HomeBestSellers), two rows of six from lg, in the same card as the listings. Left out when there is nothing to show. --}}
@if ($products->isNotEmpty())
    <section class="py-12 sm:py-16" aria-labelledby="home-bestsellers" data-home-bestsellers>
        <x-ui.container>
            <x-ui.section-heading id="home-bestsellers" title="Best sellers" />

            <ul class="mt-8 grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
                @foreach ($products as $product)
                    <x-storefront.product-card :product="$product" data-home-bestseller />
                @endforeach
            </ul>
        </x-ui.container>
    </section>
@endif
