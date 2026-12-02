@props(['tile', 'size' => 'sm'])

{{--
    One brand on /brands. A link to the brand's products, so it works without JavaScript; with JavaScript it toggles the
    brand (the parent page's Alpine scope: toggle, isSelected, visible). White with a thin border; on hover it turns light teal,
    lifts a little and takes a teal edge. A selected tile keeps a teal ring and a tick. A brand without a logo shows its initials
    on the pastel circle (App\Domain\Catalogue\Brands\Monogram) with its name.
--}}
@php
    $large = $size === 'lg';
    $colours = $tile->monogramColours();
@endphp

<li x-show="visible(@js($tile->slug))" data-brand="{{ $tile->slug }}">
    <a
        href="{{ route('brands.show', $tile->slug) }}"
        x-on:click.prevent="toggle(@js($tile->slug))"
        x-on:keydown.space.prevent="toggle(@js($tile->slug))"
        x-bind:role="'button'"
        x-bind:aria-pressed="isSelected(@js($tile->slug)).toString()"
        x-bind:class="isSelected(@js($tile->slug)) && 'ring-2 ring-brand-teal bg-brand-teal-light'"
        @class([
            'group relative flex h-full w-full flex-col items-center rounded-lg border border-border text-center transition duration-150',
            'bg-white text-ink hover:-translate-y-0.5 hover:border-brand-teal hover:bg-brand-teal-light hover:shadow-md',
            'p-3' => $large,
            'p-2' => ! $large,
        ])
        title="{{ $tile->name }}"
    >
        <span @class(['flex w-full flex-1 items-center justify-center', 'aspect-[3/2]'])>
            @if ($tile->logoUrl !== null)
                <img src="{{ $tile->logoUrl }}" alt="" loading="lazy" width="360" height="240" class="h-full w-full object-contain">
            @else
                <span class="flex flex-col items-center gap-1.5 px-1" aria-hidden="true">
                    <span class="flex h-11 w-11 items-center justify-center rounded-full text-base font-bold" style="background-color: #{{ ltrim($colours['background'], '#') }}; color: #{{ ltrim($colours['text'], '#') }}">{{ $tile->monogram() }}</span>
                    <span class="line-clamp-2 break-words text-sm font-semibold leading-tight">{{ $tile->name }}</span>
                </span>
            @endif
        </span>

        {{-- The count is quiet until the tile is hovered or focused. It is a plain number inside the span the tests read. --}}
        <span aria-hidden="true" @class(['mt-1 text-ink-muted transition-colors group-hover:text-ink', 'text-sm' => $large, 'text-xs' => ! $large])>
            <span class="font-semibold tabular-nums" data-brand-count>{{ $tile->productCount }}</span> {{ Str::plural('product', $tile->productCount) }}
        </span>

        <span
            x-show="isSelected(@js($tile->slug))"
            x-cloak
            aria-hidden="true"
            class="absolute right-1.5 top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-brand-navy text-white"
        >
            <svg viewBox="0 0 20 20" fill="currentColor" class="h-3.5 w-3.5"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-8 8a1 1 0 0 1-1.4 0l-4-4a1 1 0 1 1 1.4-1.4L8 12.6l7.3-7.3a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
        </span>

        {{-- The name is for screen readers (and the tooltip): the visible tile shows the logo. --}}
        <span class="sr-only">{{ $tile->name }}, {{ $tile->productCount }} {{ Str::plural('product', $tile->productCount) }}</span>
    </a>
</li>
