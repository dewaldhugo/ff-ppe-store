{{-- "Shop by brand": a slowly drifting row of logos under the trust strip, each a link to that brand's products (App\Domain\Catalogue\Home\HomeBrandStrip, config/homepage.php). Left out when there is no brand to show. --}}
@if ($tiles !== [])
    <section class="bg-surface-muted border-y border-border py-12 sm:py-16" aria-labelledby="home-brands" data-home-brands>
        <x-ui.container>
            <x-ui.section-heading id="home-brands" :title="(string) config('homepage.brands.title', 'Shop by brand')" />

            {{-- A row of logos that drifts slowly left (see .brand-row in resources/css/app.css): the list is there twice, so the loop has no jump,
                 and the second copy is hidden from keyboards and screen readers (inert). The pointer or keyboard focus holds it still It keeps moving whatever the "reduce motion" setting says. --}}
            <div class="brand-row mt-8" data-home-brand-row>
                <div class="brand-row-track flex w-max">
                    @foreach ([false, true] as $copy)
                        <ul class="flex shrink-0 items-center gap-[1.1475rem] pr-[1.1475rem] sm:gap-[1.9125rem] sm:pr-[1.9125rem]" @if ($copy) inert aria-hidden="true" data-home-brand-copy @else data-home-brand-list @endif>
                            @foreach ($tiles as $tile)
                                <li @unless ($copy) data-home-brand="{{ $tile->slug }}" @endunless>
                                    <a href="{{ route('brands.show', $tile->slug) }}" class="brand-logo flex h-[5.5rem] w-[9.9rem] items-center justify-center rounded-md text-center text-ink sm:h-[7.7rem] sm:w-[13.2rem]" title="{{ $tile->name }}">
                                        @if ($tile->logoUrl !== null)
                                            <img src="{{ $tile->logoUrl }}" alt="" loading="lazy" decoding="async" width="360" height="240" class="h-full w-full object-contain">
                                        @else
                                            <span aria-hidden="true" class="line-clamp-3 break-words px-2 text-sm font-semibold leading-tight">{{ $tile->name }}</span>
                                        @endif

                                        {{-- A logo has no visible label, so the name is for screen readers (and the tooltip). --}}
                                        <span class="sr-only">{{ $tile->name }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </div>
            </div>

            {{-- Centred, like the Browse all categories button under the category cards. --}}
            <div class="mt-8 text-center" data-home-brands-all-wrap>
                <x-ui.button-outline :href="route('brands')" shape="md" data-home-brands-all>View all brands</x-ui.button-outline>
            </div>
        </x-ui.container>
    </section>
@endif
