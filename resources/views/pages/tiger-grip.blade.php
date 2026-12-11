{{--
    Tiger Grip anti-slip overshoes: a landing page for the brand, in the storefront layout. Route: /tiger-grip (route name tiger-grip).

    The heading, then the banner across the full width of the page, then two columns: the client's copy on the left and the Vimeo video
    on the right (one above the other on a phone). Under them the slip resistance results, every product of the Lunar brand "Tiger Grip"
    (BrandRange, from the search index) and the brands that use them. Images are in public/images/tiger-grip.
--}}
@php
    $industries = ['Hotels, restaurants', 'Manufacturing, plants', 'Food industry', 'Industrial cleaning & care for people', 'Pharmaceutical industry, hospitals, laboratories', 'Retail', 'Oil & gas', 'Construction', 'Warehouses'];
@endphp

<x-layouts.storefront title="Tiger Grip Anti-Slip Overshoes" description="Tiger Grip anti-slip overshoes: grip up to 240% above the level the standards require, for hotels, food, manufacturing, construction and more." :canonical="route('tiger-grip')" :full="true">
    <article data-tiger-grip>
        <x-ui.container class="pt-8">
            <x-ui.section-heading tag="h1" title="Tiger Grip anti-slip overshoes" />
        </x-ui.container>

        {{-- The whole width of the page, edge to edge. --}}
        <img src="{{ asset('images/tiger-grip/banner.png') }}" alt="Tiger Grip Engineering: walk with traction on all surfaces" width="1340" height="150" class="mt-6 block h-auto w-full" data-tiger-grip-banner>

        <x-ui.container class="pb-12 pt-10">
            <div class="grid gap-10 lg:grid-cols-2 lg:gap-12" data-tiger-grip-intro>
                <div class="space-y-4 leading-relaxed text-ink" data-tiger-grip-text>
                    <p>Tiger Grip anti-slip overshoes are required in many areas of activity, namely:</p>

                    <ul class="list-disc space-y-1 pl-5">
                        @foreach ($industries as $industry)
                            <li>{{ $industry }}</li>
                        @endforeach
                    </ul>

                    <p>Research suggests that 40% of work accidents are caused by a lack of traction on the floor.</p>

                    <p>Work safety is a major issue today for companies of all sizes. Whether it is at a large corporation in the manufacturing sector or at an SME in the construction sector, making it safe for people to move around is part of the employer's responsibility.</p>
                </div>

                <div data-tiger-grip-video>
                    <div class="aspect-video w-full">
                        <iframe title="Tiger Grip anti-slip overshoes video" src="https://player.vimeo.com/video/390927229?h=e23792852e" loading="lazy" frameborder="0" referrerpolicy="strict-origin-when-cross-origin" allow="autoplay; fullscreen; picture-in-picture; clipboard-write; encrypted-media; web-share" allowfullscreen class="h-full w-full rounded border border-border"></iframe>
                    </div>
                </div>
            </div>

            <section class="mt-12 grid items-start gap-10 lg:grid-cols-2 lg:gap-12" data-tiger-grip-law>
                <div class="space-y-4 leading-relaxed text-ink" data-tiger-grip-law-text>
                    <h2 class="text-xl text-brand-navy sm:text-2xl">Employee safety: the law and company liability</h2>
                    <p>Employers are required to identify the risks of slipping, falling, impacts or injury that exist on their premises, including for their employees as they move about. They are also obliged to protect the health of their employees and keep them safe as they do their work. If an employer is found to be negligent in regards to safety, they may face civil and criminal penalties.</p>

                    <h2 class="pt-4 text-xl text-brand-navy sm:text-2xl">Outstanding grip and anti-fouling coefficients</h2>
                    <p>Our grip performance is up to 240% of the level required by general standards. That is what makes our expertise valuable: fundamental, high standards to protect your feet and make it safe to move around.</p>
                </div>

                <img src="{{ asset('images/tiger-grip/slip-resistance-results.png') }}" alt="Slip resistance results: Tiger Grip against the minimum value of the standard. SRA ceramic and detergent, flat 0.56 against 0.32 (+75%), heel 0.63 against 0.28 (+125%). SRB steel and oil, flat 0.62 against 0.18 (+240%), heel 0.41 against 0.13 (+215%)." width="640" height="260" loading="lazy" class="h-auto w-full rounded border border-border" data-tiger-grip-results>
            </section>

            <section class="mt-12" aria-labelledby="tiger-grip-products" data-tiger-grip-products>
                <x-ui.section-heading id="tiger-grip-products" title="Tiger Grip overshoes" class="mb-6" />
                <x-storefront.brand-range brand="Tiger Grip" />
            </section>

            <hr class="mt-12 border-border" data-tiger-grip-rule>

            <section class="mt-12" aria-labelledby="tiger-grip-references" data-tiger-grip-references>
                <x-ui.section-heading id="tiger-grip-references" title="Who uses Tiger Grip" class="mb-6" />
                <img src="{{ asset('images/tiger-grip/brand-references.png') }}" alt="Companies that use Tiger Grip: Lidl, Nestlé, Airbus, Air Liquide, DHL and Eiffage" width="1000" height="130" loading="lazy" class="h-auto w-full">
            </section>
        </x-ui.container>
    </article>
</x-layouts.storefront>
