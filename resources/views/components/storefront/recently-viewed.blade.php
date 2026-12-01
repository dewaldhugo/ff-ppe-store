@props(['exclude' => null, 'limit' => 6, 'band' => false])

{{--
    "Recently viewed": the products this visitor has opened lately (App\Domain\Catalogue\Recent\RecentlyViewed, in the session),
    newest first, on the same card as the listings. Nothing is drawn while there are none, so a first visit shows no empty heading.
    On the product page the product itself is left out.
--}}
@php
    $recent = app(\App\Domain\Catalogue\Recent\RecentlyViewed::class)->products($exclude === null ? null : (int) $exclude, (int) $limit);
@endphp

@if ($recent->isNotEmpty())
    {{-- `band` (the home page): a full-width tinted band with the section centred in it, as the other tinted sections of the home page. --}}
    @if ($band)
        <div class="border-y border-border bg-surface-muted py-12 sm:py-16" data-recent-band>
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
