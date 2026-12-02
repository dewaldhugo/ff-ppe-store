{{--
    /brands. A row of the most popular brands, then every brand in A to Z groups with a jump bar. Each tile is a link to that
    brand's products, so the page works without JavaScript. With JavaScript a tile toggles the brand instead, the search box and
    the category chips narrow the tiles, and "View products" opens /brands/{slugs} for every selected brand.
--}}
@php
    $items = [];
    $labels = [];

    foreach ($tiles as $tile) {
        $items[$tile->slug] = ['n' => Str::lower($tile->name), 'c' => $categoryKeys[$tile->slug] ?? []];
        $labels[$tile->slug] = $tile->name;
    }
@endphp

<x-layouts.storefront
    title="Brands"
    description="Shop safety footwear, workwear and PPE by brand. Choose one or more brands to see their products."
    :canonical="route('brands')"
>
    <div
        x-data="{
            selected: [],
            query: '',
            category: null,
            items: @js($items),
            labels: @js($labels),
            base: @js(route('brands')),
            toggle(slug) {
                this.selected = this.selected.includes(slug)
                    ? this.selected.filter((s) => s !== slug)
                    : [...this.selected, slug];
            },
            isSelected(slug) {
                return this.selected.includes(slug);
            },
            visible(slug) {
                const item = this.items[slug];

                return item.n.includes(this.query.trim().toLowerCase())
                    && (this.category === null || item.c.includes(this.category));
            },
            groupVisible(slugs) {
                return slugs.some((slug) => this.visible(slug));
            },
            get filtering() {
                return this.query.trim() !== '' || this.category !== null;
            },
            get noMatches() {
                return ! Object.keys(this.items).some((slug) => this.visible(slug));
            },
            get url() {
                return this.base + '/' + [...this.selected].sort().join(',');
            },
            get selectedNames() {
                return this.selected.map((slug) => this.labels[slug]).join(', ');
            },
        }"
    >
        {{-- The heading, with how many brands there are. --}}
        <x-ui.section-heading title="Shop by brand" tag="h1">
            Trusted UK and EU safety brands. Choose one or more, then view their products together.
        </x-ui.section-heading>

        <p class="mt-2 text-sm font-semibold text-ink-muted" data-brands-total>
            {{ count($tiles) }} brands, {{ number_format($productTotal) }} products
        </p>

        {{-- Search and the category chips. Both need JavaScript, so they are hidden without it. --}}
        <div class="mt-6 space-y-4 no-js:hidden" data-brand-filters>
            <div>
                <label for="brand-filter" class="sr-only">Find a brand</label>
                <input
                    id="brand-filter"
                    type="search"
                    x-model="query"
                    placeholder="Find a brand"
                    autocomplete="off"
                    class="w-full rounded-lg border border-border-strong px-4 py-3 text-base sm:max-w-xl"
                >
            </div>

            @if ($categories !== [])
                <div class="flex flex-wrap gap-2" role="group" aria-label="Filter brands by category" data-brand-categories>
                    <button
                        type="button"
                        x-on:click="category = null"
                        x-bind:aria-pressed="(category === null).toString()"
                        x-bind:class="category === null ? 'border-brand-navy bg-brand-navy text-white' : 'border-border-strong bg-white text-ink hover:bg-surface-muted'"
                        class="rounded-full border px-4 py-1.5 text-sm font-semibold transition-colors"
                    >All brands</button>

                    @foreach ($categories as $category)
                        <button
                            type="button"
                            x-on:click="category = category === @js($category['key']) ? null : @js($category['key'])"
                            x-bind:aria-pressed="(category === @js($category['key'])).toString()"
                            x-bind:class="category === @js($category['key']) ? 'border-brand-navy bg-brand-navy text-white' : 'border-border-strong bg-white text-ink hover:bg-surface-muted'"
                            class="rounded-full border px-4 py-1.5 text-sm font-semibold transition-colors"
                            data-brand-category="{{ $category['key'] }}"
                        >{{ $category['name'] }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- The most popular brands, bigger. Left out while the page is being filtered. --}}
        <section class="mt-8" x-show="! filtering" aria-labelledby="brands-popular" data-brands-popular>
            <h2 id="brands-popular" class="text-xl font-bold text-ink">Popular brands</h2>

            <ul class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5" data-testid="brand-featured">
                @foreach ($featured as $tile)
                    <x-storefront.brand-tile :tile="$tile" size="lg" />
                @endforeach
            </ul>
        </section>

        {{-- The jump bar: a link to each letter that has a brand. Plain anchors, so it works without JavaScript. --}}
        <nav class="mt-10 border-y border-border py-3" x-show="! filtering" aria-label="Jump to a letter" data-brand-jump>
            <ul class="flex flex-wrap gap-x-1 gap-y-1">
                @foreach (array_keys($groups) as $letter)
                    <li>
                        <a href="#brands-{{ $letter === '#' ? 'other' : Str::lower($letter) }}" class="flex h-9 min-w-9 items-center justify-center rounded px-2 text-sm font-bold text-brand-blue hover:bg-brand-teal-light">{{ $letter }}</a>
                    </li>
                @endforeach
            </ul>
        </nav>

        {{-- Every brand, A to Z. --}}
        <div class="mt-6 space-y-8" data-brands-all>
            @foreach ($groups as $letter => $group)
                @php $groupSlugs = array_map(fn ($tile): string => $tile->slug, $group); @endphp
                <section
                    id="brands-{{ $letter === '#' ? 'other' : Str::lower($letter) }}"
                    class="scroll-mt-24"
                    x-show="groupVisible(@js($groupSlugs))"
                    aria-labelledby="brands-heading-{{ $letter === '#' ? 'other' : Str::lower($letter) }}"
                    data-brand-group="{{ $letter }}"
                >
                    <h2 id="brands-heading-{{ $letter === '#' ? 'other' : Str::lower($letter) }}" class="border-b border-border pb-2 text-2xl font-bold text-ink">{{ $letter }}</h2>

                    <ul class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 xl:grid-cols-8" data-testid="brand-grid">
                        @foreach ($group as $tile)
                            <x-storefront.brand-tile :tile="$tile" />
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        <p x-show="noMatches" x-cloak class="mt-8 text-ink-muted">
            No brand matches that.
        </p>

        {{-- The selection bar: sticks to the bottom of the window once a brand is picked. --}}
        <div
            x-show="selected.length > 0"
            x-cloak
            x-transition.opacity
            class="sticky bottom-0 z-10 mt-10 rounded-t-lg border-t-2 border-brand-teal bg-white py-4 shadow-lg"
            data-brand-selection
        >
            <div class="flex flex-wrap items-center justify-between gap-3 px-4">
                <div class="min-w-0">
                    <p class="font-semibold" aria-live="polite" x-text="selected.length === 1 ? '1 brand selected' : selected.length + ' brands selected'"></p>
                    <p class="truncate text-sm text-ink-muted" x-text="selectedNames"></p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" class="text-sm font-semibold text-brand-blue underline hover:no-underline" x-on:click="selected = []">Clear</button>
                    <x-ui.button :href="route('brands')" x-bind:href="url">View products</x-ui.button>
                </div>
            </div>
        </div>
    </div>
</x-layouts.storefront>
