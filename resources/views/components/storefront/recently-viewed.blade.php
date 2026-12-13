@props(['exclude' => null, 'limit' => 6, 'band' => false, 'flush' => false])

{{--
    "Recently viewed": the products this visitor has opened lately (App\Domain\Catalogue\Recent\RecentlyViewed, in the session),
    newest first, on the same card as the listings. Nothing is drawn while there are none, so a first visit shows no empty heading.
    On the product page the product itself is left out.
--}}
@php
    $recent = app(\App\Domain\Catalogue\Recent\RecentlyViewed::class)->products($exclude === null ? null : (int) $exclude, (int) $limit);
@endphp

@if ($recent->isNotEmpty())
    {{--
        `band`: a full-width tinted band with the section centred in it, as the other tinted sections of the home page. It breaks
        out of whatever container holds it (the product page's content sits in one; the home page, passed `full`, has none to
        break out of, and the breakout classes are then simply a no-op), so the caller only has to centre the section itself.
        `flush`: when this is the last thing on the page (the product page), cancels the page container's own bottom padding
        (py-8, so -mb-8), so the band's border sits flush against the footer instead of leaving a stray gap of plain background.
    --}}
    @if ($band)
        <div class="relative left-1/2 mt-10 w-screen -translate-x-1/2 border-y border-border bg-surface-muted py-12 sm:py-16 {{ $flush ? '-mb-8' : '' }}" data-recent-band>
    @else
        {{-- A full-width rule marks this as a separate, site-wide feature, not more of whatever page content came above it. --}}
        <hr class="relative left-1/2 mt-10 w-screen -translate-x-1/2 border-border">
    @endif
    <section aria-labelledby="recently-viewed-heading" {{ $band ? $attributes : $attributes->class('mt-10') }} data-recently-viewed>
        <h2 id="recently-viewed-heading" class="text-xl font-bold">Recently viewed</h2>
        <ul class="mt-4 grid grid-cols-2 gap-4 md:grid-cols-3 2xl:grid-cols-6">
            @foreach ($recent as $product)
                <x-storefront.product-card :product="$product" data-recent-product="{{ $product->id }}" />
            @endforeach
        </ul>
    </section>
    @if ($band)
        </div>
    @endif
@endif
