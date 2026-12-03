{{--
    The Product Spotlight: every campaign is on the page (App\Domain\Catalogue\Home\HomeSpotlight: the admin's Spotlight banners,
    or config/homepage.php), one picked at random to show first, and the arrows beside the heading (the video section's) slide the next or
    previous one in, round and round. The others are inert until they are shown. The campaign image sits beside the top of the product page, as it is there: the brand, the
    name, the title, the short description, the price (signed-in customers only, like every price), whether it is in
    stock, the colour and size options, and two buttons: Order now (a guest sees Log in to order) and View product.
    It is all read from the catalogue, so nothing is written twice. The colours are swatches that open the product
    page on that colour; sizes are shown, as to a guest on the product page, and are chosen there. Not shown when
    no campaign has a published product. Images are served from public/images/home.
--}}
@if ($campaigns !== [])
    <section
        class="bg-surface-muted border-y border-border py-12 sm:py-16"
        aria-labelledby="home-featured"
        data-home-featured
        x-data="{ page: {{ $start }}, count: {{ count($campaigns) }}, show(i) { this.page = (i + this.count) % this.count; } }"
    >
        <x-ui.container>
            <div class="relative">
                <x-ui.section-heading id="home-featured" title="Product Spotlight" />

                @if (count($campaigns) > 1)
                    {{-- Beside the heading, at the right, as in the video section: previous, where you are, next. Needs JavaScript (Alpine). --}}
                    <div class="absolute right-0 top-0 flex items-center gap-3" x-cloak data-spotlight-pager>
                        <button type="button" class="flex size-10 items-center justify-center rounded-full border border-border-strong bg-white text-ink transition-colors hover:border-brand-teal hover:bg-brand-teal-light focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-blue" aria-label="Previous spotlight" x-on:click="show(page - 1)" data-spotlight-prev>
                            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>
                        </button>

                        <span class="min-w-12 text-center text-sm text-ink-muted" aria-live="polite" data-spotlight-position><span x-text="page + 1">{{ $start + 1 }}</span> / {{ count($campaigns) }}</span>

                        <button type="button" class="flex size-10 items-center justify-center rounded-full border border-border-strong bg-white text-ink transition-colors hover:border-brand-teal hover:bg-brand-teal-light focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-blue" aria-label="Next spotlight" x-on:click="show(page + 1)" data-spotlight-next>
                            <svg class="size-5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8.25 4.5 7.5 7.5-7.5 7.5"/></svg>
                        </button>
                    </div>
                @endif
            </div>

            {{-- A row of slides inside a clipped viewport; the arrows slide the row. A slide out of sight is inert, so a keyboard never lands in it. --}}
            <div class="mt-8 overflow-hidden" data-spotlight-viewport>
                <div class="flex transition-transform duration-500 ease-in-out" style="transform: translateX(-{{ $start * 100 }}%)" x-bind:style="'transform: translateX(-' + (page * 100) + '%)'" data-spotlight-track>
                    @foreach ($campaigns as $slide => $pick)
                        @php
                            $options = $pick['options'];
                            $inStock = $pick['inStock'];
                            $spotlight = $pick['spotlight'];
                            $product = $pick['product'];
                            $name = (string) $product->translateAttribute('name');
                            $title = (string) $product->translateAttribute('title');
                            $short = \App\Support\PlainText::from($product->translateAttribute('short_description'));
                            $price = $priceDisplay->fromPrice($product);
                            $hasRange = $priceDisplay->varies($product->variants);
                            $url = route('product', $product->defaultUrl?->slug ?? $spotlight['slug']);
                            $selectedColour = collect($options)->firstWhere('handle', 'colour')['selected'] ?? null;
                            $orderUrl = $url.($selectedColour !== null ? '?colour='.$selectedColour : '');
                            $signedIn = $priceDisplay->visible();
                        @endphp

                        <div class="w-full shrink-0" @if ($slide !== $start) inert @endif x-bind:inert="page !== {{ $slide }}" data-spotlight-slide>
                        <div class="grid items-center gap-8 rounded-lg border border-border bg-white p-5 sm:p-8 lg:grid-cols-[min(var(--banner-width),55%)_minmax(0,1fr)] lg:gap-12" style="--banner-width: {{ (int) round(((int) $spotlight['width']) * 700 / max(1, (int) $spotlight['height'])) }}px" data-spotlight>
                {{-- From lg the image column is as wide as the banner is at its 700px height (every banner is 700px high; the width varies), and never more than 55% of the block, so the details keep room. --}}
                <figure class="mx-auto w-full max-w-sm lg:max-w-none" data-spotlight-figure>
                    <a href="{{ $url }}" class="block rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-blue" data-spotlight-banner-link>
                    <picture>
                        @if ($spotlight['webp'] ?? false)
                            <source type="image/webp" srcset="{{ asset('images/home/'.$spotlight['file'].'.webp') }}">
                        @endif
                        <img
                            src="{{ $spotlight['image_url'] ?? asset('images/home/'.$spotlight['file'].'.jpg') }}"
                            alt="{{ $spotlight['alt'] }}"
                            width="{{ $spotlight['width'] }}"
                            height="{{ $spotlight['height'] }}"
                            loading="lazy"
                            decoding="async"
                            class="h-auto w-full rounded-lg"
                            data-featured-image
                        >
                    </picture>
                    </a>
                </figure>

                <div>
                    {{-- As on the product page: the brand's logo, or its name when there is no logo, linking to its products. --}}
                    @if ($pick['brand'] !== null)
                        <a href="{{ route('brands.show', $pick['brand']['slug']) }}" class="mb-3 inline-block">
                            @if ($pick['brand']['logoUrl'] !== null)
                                <img src="{{ $pick['brand']['logoUrl'] }}" alt="{{ $pick['brand']['name'] }}" width="100" class="h-auto w-[100px]" data-spotlight-brand>
                            @else
                                <span class="text-sm uppercase tracking-wide text-ink-muted hover:underline" data-spotlight-brand>{{ $pick['brand']['name'] }}</span>
                            @endif
                        </a>
                    @endif

                    <h3 class="flex flex-wrap items-center gap-x-3 gap-y-1 text-3xl font-bold leading-tight tracking-tight text-ink" data-spotlight-name>{{ $name }}@if (filled($pick['safetyClass']))<span class="rounded bg-brand-teal-light px-3 text-[1.41075rem] text-brand-navy" data-name-class>{{ $pick['safetyClass'] }}</span>@endif</h3>

                    @if (filled($title))
                        <p class="mt-2 text-lg text-ink-muted" data-spotlight-title>{{ $title }}</p>
                    @endif

                    @if (filled($short))
                        <p class="mt-3 text-ink-muted" data-spotlight-short>{{ $short }}</p>
                    @endif

                    @if ($price)
                        <p class="mt-4" data-price>
                            @if ($hasRange)
                                <span class="text-ink-muted">From</span>
                            @endif
                            <span class="text-[2.03148rem] font-semibold text-brand-navy">{{ $price->formatted() }}</span>
                            <span class="text-sm text-ink-muted">{{ $price->suffix() }}</span>
                        </p>
                    @endif

                    <p class="mt-2 text-sm font-semibold" data-spotlight-stock>{{ $inStock ? 'In stock' : 'Out of stock' }}</p>

                    <x-storefront.ships-to :product="$product" class="mt-2" />

                    <div class="mt-5 space-y-5" data-spotlight-options>
                        @foreach ($options as $option)
                            @if ($option['fixed'])
                                {{-- A single value needs no picker. --}}
                                <p data-option="{{ $option['handle'] }}" data-fixed>
                                    <span class="font-semibold">{{ $option['name'] }}:</span>
                                    {{ $option['values'][0]['name'] }}
                                    @if ($option['handle'] === 'shoe_size' && isset($pick['euSizes'][$option['values'][0]['key']]))
                                        <span class="text-sm text-ink-muted">(EU {{ $pick['euSizes'][$option['values'][0]['key']] }})</span>
                                    @endif
                                    @if (str_ends_with($option['handle'], '_size'))
                                        <a href="{{ route('size-guide') }}" class="ml-3 inline-flex items-center rounded border border-border bg-surface-muted px-2.5 py-1 align-middle text-xs font-semibold text-ink-muted hover:bg-border">Size guide</a>
                                    @endif
                                </p>
                            @else
                                <div data-option="{{ $option['handle'] }}">
                                    <p class="font-semibold">
                                        {{ $option['name'] }}@if ($option['selected'] !== null): <span class="font-normal">{{ collect($option['values'])->firstWhere('key', $option['selected'])['name'] ?? '' }}</span>@endif
                                        @if (str_ends_with($option['handle'], '_size'))
                                            <a href="{{ route('size-guide') }}" class="ml-3 inline-flex items-center rounded border border-border bg-surface-muted px-2.5 py-1 align-middle text-xs font-semibold text-ink-muted hover:bg-border">Size guide</a>
                                        @endif
                                    </p>

                                    <ul class="mt-2 flex flex-wrap gap-2">
                                        @foreach ($option['values'] as $value)
                                            @php
                                                $isColour = $option['handle'] === 'colour';
                                                $available = $value['available'];
                                                $chip = 'flex min-h-11 min-w-12 items-center justify-center gap-2 rounded border px-3.5 py-2 text-base';
                                            @endphp
                                            <li data-value="{{ $value['key'] }}">
                                                @if ($isColour && $available)
                                                    <a
                                                        href="{{ $url }}?colour={{ $value['key'] }}"
                                                        @class([
                                                            $chip,
                                                            'border-brand-blue bg-brand-blue text-white' => $value['selected'],
                                                            'border-border-strong bg-white hover:border-brand-blue' => ! $value['selected'],
                                                        ])
                                                        @if ($value['selected']) aria-current="true" @endif
                                                        data-spotlight-colour
                                                    >
                                                        <x-ui.swatch :hexes="\App\Domain\Catalogue\Options\ColourSwatch::hexes($value['name'], $value['meta']['hex'] ?? null)" aria-hidden="true" class="h-4 w-4" />
                                                        <span>{{ $value['name'] }}</span>
                                                    </a>
                                                @else
                                                    <span
                                                        @class([
                                                            $chip,
                                                            'cursor-default border-border-strong bg-white' => $available,
                                                            'cursor-not-allowed border-border bg-surface-muted text-ink-muted line-through' => ! $available,
                                                        ])
                                                        @if (! $available) title="Out of stock" @endif
                                                    >
                                                        @if ($isColour)
                                                            <x-ui.swatch :hexes="\App\Domain\Catalogue\Options\ColourSwatch::hexes($value['name'], $value['meta']['hex'] ?? null)" aria-hidden="true" class="h-4 w-4" />
                                                        @endif
                                                        <span>{{ $value['name'] }}</span>
                                                        @if ($option['handle'] === 'shoe_size' && isset($pick['euSizes'][$value['key']]))
                                                            <span class="text-sm opacity-75">EU {{ $pick['euSizes'][$value['key']] }}</span>
                                                        @endif
                                                        @if (! $available)
                                                            <span class="sr-only">(out of stock)</span>
                                                        @endif
                                                    </span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        @endforeach
                    </div>

                    {{-- Ordering is for signed-in customers: they go to the product page on the colour shown, to choose a
                         size and a quantity. A guest is sent to log in. Everyone can open the product. --}}
                    <div class="mt-6 flex flex-wrap items-center gap-3" data-spotlight-actions>
                        @if ($signedIn)
                            <x-ui.button :href="$orderUrl" data-spotlight-order>Order now</x-ui.button>
                        @else
                            <x-ui.button :href="route('login')" data-spotlight-order>Log in to order</x-ui.button>
                        @endif

                        <x-ui.button-outline :href="$url" shape="md" data-spotlight-link>View {{ $name }}</x-ui.button-outline>
                    </div>
                </div>
                        </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </x-ui.container>
    </section>
@endif
