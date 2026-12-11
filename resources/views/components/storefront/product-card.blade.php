{{--
    A product card, as in the category listings, the home page picks and the related products on a product page: thumbnail, colour
    swatches, brand, name, title, price and the "View product" button, and the compare and favourite icons on the picture. The whole card is one link
    (the name link is stretched over it). Needs `brand`, `defaultUrl`, `thumbnail`, `variants.prices` and
    `variants.values.option` loaded. Prices follow PriceDisplay, so guests see none. Renders the <li>, so place it in a list.
--}}
@props(['product'])

@php
    $price = app(\App\Domain\Pricing\PriceDisplay::class)->fromPrice($product);
    $inStock = $product->variants->sum('stock') > 0;
    $varies = app(\App\Domain\Pricing\PriceDisplay::class)->varies($product->variants);
    $swatches = \App\Domain\Catalogue\Options\ProductSwatches::for($product);
    $safetyClass = trim((string) $product->attr('safety_class'));
@endphp

<li {{ $attributes->class('group relative flex flex-col rounded border border-border p-3 transition-colors hover:border-brand-teal') }}>
    <div class="card-backdrop aspect-square overflow-hidden rounded">
        @if ($product->thumbnail)
            <img
                src="{{ $product->thumbnail->getUrl('thumb') }}"
                alt="{{ trim(($product->brand?->name ?? '').' '.$product->translateAttribute('name')) }}"
                loading="lazy"
                width="300"
                height="300"
                class="card-picture"
            >
        @endif

        @unless ($inStock)
            <span class="absolute left-2 top-2 rounded bg-brand-blue px-2 py-1 text-xs font-semibold text-white">Out of stock</span>
        @endunless

        {{-- The safety class, top right of the picture: the empty space above a shoe on the common baseline, and off the name line. --}}
        @if (filled($safetyClass))
            <span class="absolute right-2 top-2 rounded bg-white px-2 py-1 text-xs font-semibold text-brand-navy" data-card-class>{{ $safetyClass }}</span>
        @endif

        {{-- Compare and favourite: a pair of round icons at the bottom right of the picture, shown when the card is hovered or has focus (always on a touch screen, and
             always while one is switched on). Above the card's stretched link (z-10). A guest has no favourite icon. --}}
        <div class="card-actions absolute bottom-2 right-2 z-10 flex gap-1.5" data-card-actions>
            <x-storefront.favourite-button :product="$product" variant="icon" />
            <x-storefront.compare-toggle :product="$product" variant="icon" />
        </div>
    </div>

    @if ($swatches !== [])
        {{-- Display only: not links, and no colour is marked as selected. --}}
        <p class="mt-3 flex flex-wrap justify-center gap-1.5" data-swatches>
            <span class="sr-only">Colours: {{ implode(', ', array_column($swatches, 'name')) }}</span>
            @foreach ($swatches as $swatch)
                <x-ui.swatch :hexes="$swatch['hexes']" data-swatch aria-hidden="true" class="h-4 w-4" />
            @endforeach
        </p>
    @endif

    <p class="mt-3 text-xs uppercase tracking-wide text-ink-muted">{{ $product->brand?->name }}</p>
    <h3 class="py-1.5 text-[0.88172rem] font-semibold">
        <a href="{{ route('product', $product->defaultUrl?->slug ?? $product->id) }}" class="after:absolute after:inset-0 hover:underline">
            {{ $product->translateAttribute('name') }}
        </a>
    </h3>
    <p class="text-sm text-ink-muted">{{ $product->translateAttribute('title') }}</p>

    {{-- Pinned to the bottom of the card, so every card in a row is the same height and the buttons line up, with or without a price. --}}
    <div class="mt-auto flex flex-col">
        @if ($price)
            <p class="pt-2" data-price>
                @if ($varies)
                    <span class="text-sm text-ink-muted">From</span>
                @endif
                <span class="font-bold">{{ $price->formatted() }}</span>
                <span class="text-xs text-ink-muted">{{ $price->suffix() }}</span>
            </p>
        @endif

        <x-ui.card-cta class="mt-2" data-view-product>View product</x-ui.card-cta>
    </div>
</li>
