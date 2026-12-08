{{--
    The industries row: photo cards that drift sideways at a steady, slow speed, each a link to the products for that industry.
    Usage: <x-industry-slider />

    - Pure CSS, no JavaScript and no scroll controls (each card has a link button under its photo; the styles are at the end of resources/css/app.css). The
      list is rendered twice; the track slides by one copy and starts again, so it loops without a jump.
      The second copy is hidden from assistive technology, and its links are out of the tab order.
    - It fills the page container, not the full width of the page, and has no scrollbar.
    - It keeps moving when the pointer is over it (hovering a card shows it is a link and does not stop the row:
      the photo has no hover styling of its own: hovering it shows the button's hover colour instead). A button that has keyboard focus holds the row still, so it does not drift away
      from under the keyboard. The row and these hover effects all ignore the "reduce motion" setting, as the home
      hero slideshow does, by the owner's decision (so no motion-safe: on them).
    - Each card links to the search filtered by that industry: /search?industry[]=Construction. Uniform is the exception: it links to the Apparel category ($categoryLinks). The label is the
      industry's name in the product data (the `industries` attribute, the `industry` filter), so it must read
      exactly as the filter's value does.

    Images are at resources/images/industries/{slug}.webp and {slug}.jpg (240 x 224), registered
    with Vite through the import.meta.glob in resources/js/app.js.
--}}
@php
    $industries = [
        'production'   => 'Industry',
        'logistics'    => 'Logistics',
        'construction' => 'Construction',
        'medical'      => 'Medical',
        'uniform'      => 'Uniform',
        'food'         => 'Food & beverages',
        'catering'     => 'Catering',
        'tactical'     => 'Tactical',
        'assembly'     => 'Assembly',
        'automotive'   => 'Automotive',
        'chemical'     => 'Chemical',
        'cleaning'     => 'Cleaning',
        'mining'       => 'Mining',
        'oilandgas'    => 'Oil & Gas',
    ];

    // Overrides: an industry that links to a category instead of the industry filter (slug => category handle).
    $categoryLinks = ['uniform' => 'apparel'];

    $linkFor = function (string $slug, string $label) use ($categoryLinks): string {
        if (isset($categoryLinks[$slug])) {
            try {
                $url = app(\App\Domain\Catalogue\Urls\CategoryUrl::class)->forHandle($categoryLinks[$slug]);
            } catch (\Throwable) {
                $url = null;
            }

            if ($url !== null) {
                return $url;
            }
        }

        return route('search', ['industry' => [$label]]);
    };
@endphp

<section aria-label="Industries we supply" class="w-full" data-industry-row>
  <x-ui.container>
    <div class="industry-row">
    {{-- Each card has its own right margin (not a flex gap), so one copy is exactly half the track. --}}
    <ul role="list" class="industry-row-track flex w-max" data-industry-track>
        @foreach ([false, true] as $clone)
            @foreach ($industries as $slug => $label)
                <li
                    class="mr-3 w-36 shrink-0 sm:mr-4 sm:w-48 lg:w-56"
                    @if ($clone) aria-hidden="true" data-industry-clone @else data-industry-card @endif
                >
                    {{-- The photo is a link too (hovering it shows the button's hover colour, via peer-hover), but it is decorative: the button below is the link for keyboard and screen reader users, so the photo stays out of the tab order and the accessibility tree.
                         No text sits on the photo. The focus ring of the button is its own. --}}
                    <a
                        href="{{ $linkFor($slug, $label) }}"
                        class="peer relative block overflow-hidden rounded-lg bg-surface-muted"
                        tabindex="-1"
                        aria-hidden="true"
                        data-industry-link
                    >
                        <picture>
                            <source type="image/webp" srcset="{{ Vite::asset("resources/images/industries/{$slug}.webp") }}">
                            <img
                                src="{{ Vite::asset("resources/images/industries/{$slug}.jpg") }}"
                                alt=""
                                width="240"
                                height="224"
                                loading="lazy"
                                decoding="async"
                                class="aspect-square w-full object-cover object-top"
                            >
                        </picture>
                    </a>

                    {{-- The button under the photo: the industry's name, linking to the search filtered by it. --}}
                    <x-ui.button
                        :href="$linkFor($slug, $label)"
                        class="mt-3 w-full px-3! py-2.5! text-center text-sm! peer-hover:bg-brand-navy"
                        :tabindex="$clone ? '-1' : null"
                        data-industry-button
                    >{{ $label }}</x-ui.button>
                </li>
            @endforeach
        @endforeach
    </ul>
    </div>
  </x-ui.container>
</section>
