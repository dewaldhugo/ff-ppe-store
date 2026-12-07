{{--
    The "back to top" button: round, fixed to the bottom right, shown once the page has been scrolled a screen or so down.
    It scrolls smoothly to the top of the page.
    It sits above the compare bar while that bar is showing (it follows the ticks through the compare-updated event, like the bar does).
    Hidden without JavaScript, where it could do nothing but the page's own scroll keys.
--}}
@php
    $compareCount = app(\App\Domain\Compare\Compare::class)->count();
@endphp

<button
    type="button"
    class="fixed right-4 z-40 flex size-12 items-center justify-center rounded-full border border-white/40 bg-brand-teal text-white shadow-lg transition-colors hover:bg-brand-navy sm:right-6"
    x-data="{ shown: false, compare: {{ $compareCount }} }"
    x-on:scroll.window.passive="shown = window.scrollY > 600"
    x-on:compare-updated.window="compare = $event.detail.count"
    x-on:click="window.scrollTo({ top: 0, behavior: 'smooth' })"
    x-show="shown"
    x-transition.opacity
    x-bind:class="compare > 0 ? 'bottom-20' : 'bottom-4 sm:bottom-6'"
    x-cloak
    aria-label="Back to top"
    data-back-to-top
>
    <svg class="size-6" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4.5 15.75 7.5-7.5 7.5 7.5"/></svg>
</button>
