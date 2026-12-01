@props(['count' => 10])

{{--
    Greyed placeholder cards, the shape of a product card (picture, swatches, brand, name, description, button), shown in a listing while
    its next page of results loads (wire:loading on the listing; `hidden` until Livewire shows it). Decorative: hidden from screen readers, which are told once that it is loading.
    The grid classes are the listing's own, so the placeholders sit where the cards will.
--}}
<div {{ $attributes }} role="status" data-product-skeletons>
    <span class="sr-only">Loading products</span>

    <ul class="grid animate-pulse grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5" aria-hidden="true">
        @for ($i = 0; $i < $count; $i++)
            <li class="flex flex-col rounded border border-border p-3" data-product-skeleton>
                <div class="aspect-square rounded bg-border"></div>
                <div class="mt-3 flex justify-center gap-1.5">
                    <span class="size-4 rounded-full bg-border"></span>
                    <span class="size-4 rounded-full bg-border"></span>
                    <span class="size-4 rounded-full bg-border"></span>
                </div>
                <div class="mt-3 h-3 w-1/3 rounded bg-border"></div>
                <div class="mt-3 h-4 w-3/4 rounded bg-border"></div>
                <div class="mt-3 h-3 w-full rounded bg-border"></div>
                <div class="mt-2 h-3 w-2/3 rounded bg-border"></div>
                <div class="mt-6 h-10 w-full rounded bg-border"></div>
            </li>
        @endfor
    </ul>
</div>
