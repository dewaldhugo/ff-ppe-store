@props(['product', 'variant' => 'row'])

{{--
    The "Compare" tick on a product card and on the product page: open to everyone, as the choice is kept in the session
    (App\Domain\Compare\Compare). Alpine posts with fetch and ticks at once (and un-ticks if the answer is no: four products at most);
    without JavaScript the form posts and goes back to the page. Every tick on the page follows the others through the
    compare-updated event (Clear in the bar, a product taken out). It sits above the card's stretched link (relative z-10).
--}}
@php
    $compare = app(\App\Domain\Compare\Compare::class);
    $name = (string) $product->translateAttribute('name');
@endphp

<form
    method="POST"
    action="{{ route('compare.toggle', $product->id) }}"
    {{ $attributes->class('relative z-10') }}
    data-compare-form
    x-data="{
        on: {{ $compare->has((int) $product->id) ? 'true' : 'false' }},
        busy: false,
        async toggle() {
            if (this.busy) return;
            this.busy = true;
            const was = this.on;
            this.on = ! was;
            try {
                const response = await fetch(this.$root.action, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                });
                if (! response.ok) throw new Error('failed');
                const data = await response.json();
                this.on = data.on;
                window.dispatchEvent(new CustomEvent('compare-updated', { detail: data }));
            } catch (error) {
                this.on = was;
            } finally {
                this.busy = false;
            }
        }
    }"
    x-on:submit.prevent="toggle()"
    x-on:compare-updated.window="on = $event.detail.ids.includes({{ (int) $product->id }})"
>
    @csrf
    @if ($variant === 'icon')
        {{-- The round icon on a product card's picture (.card-actions): the same tick, as a pressed state. --}}
        <label
            class="card-action"
            title="Compare"
            data-on="{{ $compare->has((int) $product->id) ? 'true' : 'false' }}"
            x-bind:data-on="on.toString()"
        >
            <input type="checkbox" class="peer sr-only" x-bind:checked="on" x-on:change.prevent="toggle()" @checked($compare->has((int) $product->id)) data-compare-checkbox>
            <svg aria-hidden="true" class="size-[1.15rem]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5"/></svg>
            <span class="sr-only">Compare {{ $name }}</span>
        </label>
    @elseif ($variant === 'button')
        {{-- The product page: the card's icon and a visible label inside one solid button, the same look as Search (x-ui.button). --}}
        <label
            class="compare-button inline-flex w-full cursor-pointer items-center justify-center gap-2 rounded-md bg-brand-teal px-[0.825rem] py-[0.55rem] text-[0.9625rem] font-semibold text-white transition-colors hover:bg-brand-navy"
            data-on="{{ $compare->has((int) $product->id) ? 'true' : 'false' }}"
            x-bind:data-on="on.toString()"
        >
            <input type="checkbox" class="peer sr-only" x-bind:checked="on" x-on:change.prevent="toggle()" @checked($compare->has((int) $product->id)) data-compare-checkbox>
            <svg aria-hidden="true" class="size-[1.15rem]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5"/></svg>
            <span>Compare<span class="sr-only"> {{ $name }}</span></span>
        </label>
    @else
        <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-ink-muted hover:text-brand-blue">
            <input type="checkbox" class="size-4 cursor-pointer rounded border-border-strong accent-brand-teal" x-bind:checked="on" x-on:change.prevent="toggle()" @checked($compare->has((int) $product->id)) data-compare-checkbox>
            <span>Compare<span class="sr-only"> {{ $name }}</span></span>
        </label>
    @endif
    <noscript><button type="submit" class="ml-2 text-sm underline">{{ $compare->has((int) $product->id) ? 'Remove from compare' : 'Add to compare' }}</button></noscript>
</form>
